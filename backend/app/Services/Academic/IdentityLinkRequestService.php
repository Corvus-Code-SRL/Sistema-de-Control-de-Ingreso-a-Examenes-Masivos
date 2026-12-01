<?php

namespace App\Services\Academic;

use App\Exceptions\Academic\IdentityLinkRequestException;
use App\Models\Group;
use App\Models\IdentityLink;
use App\Models\Student;
use App\Services\Security\AuditLogService;
use App\Support\Identity\StudentEmail;
use App\Support\RecordStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Solicitar registro previo (HU-070): el docente pide que se envíe el enlace de registro de identidad a
 * los estudiantes de una nómina suya.
 *
 * Todo es por período: el del grupo. El CI y la foto se registran una vez por período (decisión del líder,
 * 1.3), así que «registrado» es tener un enlace USADO en ese período (HU-069 lo gasta al guardar).
 *
 * Confirmar solo deja los enlaces «En cola» y responde al instante; los correos los envía
 * IdentityLinkDispatchService desde el planificador. Nunca se envía a quien ya se registró en el período ni a
 * quien tiene un enlace vigente, aunque lo haya pedido otro docente (CA-4, CA-5): el índice único parcial de
 * enlace_registro_identidad garantiza un solo enlace abierto por estudiante y período.
 *
 * El resumen no devuelve CI, fotos, tokens ni enlaces (CA-2).
 */
class IdentityLinkRequestService
{
    /** Estado de cada estudiante en el resumen. */
    public const REGISTERED = 'REGISTRADO';
    public const VALID_LINK = 'ENLACE_VIGENTE';
    public const QUEUED = 'EN_COLA';
    public const SEND_ERROR = 'ERROR_ENVIO';
    public const NEEDS_REVIEW = 'REQUIERE_REVISION';
    public const PENDING = 'PENDIENTE';

    private AssistantService $assistants;

    private SubjectCatalogService $subjectCatalog;

    private AuditLogService $audit;

    public function __construct(
        AssistantService $assistants,
        SubjectCatalogService $subjectCatalog,
        AuditLogService $audit
    ) {
        $this->assistants = $assistants;
        $this->subjectCatalog = $subjectCatalog;
        $this->audit = $audit;
    }

    /** Grupos activos del docente en el período vigente, para el selector. */
    public function groups(string $teacherId): Collection
    {
        return $this->assistants->listTeacherGroups($teacherId);
    }

    /**
     * Resumen de la nómina: cada estudiante con su estado y su correo de destino, y los totales.
     *
     * @return array{id_grupo: int, periodo: string|null, vigencia_dias: int,
     *               totales: array<string, int>, estudiantes: array<int, array<string, string|bool|null>>}
     */
    public function summary(int $groupId, string $teacherId): array
    {
        $group = $this->ownGroup($groupId, $teacherId);
        $rows = $this->rosterRows($group, $teacherId);

        $totals = [
            'nomina' => count($rows),
            self::REGISTERED => 0,
            self::VALID_LINK => 0,
            self::QUEUED => 0,
            self::PENDING => 0,
            self::SEND_ERROR => 0,
            self::NEEDS_REVIEW => 0,
        ];

        foreach ($rows as $row) {
            $totals[$row['estado']]++;
        }

        return [
            'id_grupo' => (int) $group->id_grupo,
            'periodo' => $this->subjectCatalog->activePeriodName(),
            'vigencia_dias' => (int) config('sciem.registro_identidad.enlace_dias', 7),
            'totales' => $totals + [
                'a_enviar' => $totals[self::PENDING],
                'a_reintentar' => $totals[self::SEND_ERROR] + $totals[self::NEEDS_REVIEW],
            ],
            'estudiantes' => $rows,
        ];
    }

    /**
     * Deja en cola los enlaces de la nómina. Pendientes: enlace nuevo. Con error o en revisión: el enlace
     * anterior queda REVOCADO y se encola uno nuevo (reenvío explícito). Vencidos: pasan a VENCIDO y se
     * encola uno nuevo. Registrados, con enlace vigente o ya en cola: se omiten.
     *
     * @return array{encolados: int, reintentos: int, omitidos_registrados: int, omitidos_vigentes: int,
     *               ya_en_cola: int}
     */
    public function request(int $groupId, string $teacherId): array
    {
        $group = $this->ownGroup($groupId, $teacherId);

        return DB::transaction(function () use ($group, $teacherId): array {
            $periodId = (int) $group->id_gestion_periodo;
            $studentIds = $this->rosterStudentIds((int) $group->id_grupo);
            $registered = $this->registeredIds($studentIds, $periodId);

            /** @var Collection<int, IdentityLink> $openLinks */
            $openLinks = IdentityLink::query()
                ->whereIn('id_estudiante', $studentIds)
                ->where('id_gestion_periodo', $periodId)
                ->whereIn('estado', IdentityLink::OPEN)
                ->lockForUpdate()
                ->get()
                ->keyBy('id_estudiante');

            $result = ['encolados' => 0, 'reintentos' => 0, 'omitidos_registrados' => 0, 'omitidos_vigentes' => 0, 'ya_en_cola' => 0];
            $now = now();

            foreach ($studentIds as $studentId) {
                if (isset($registered[$studentId])) {
                    $result['omitidos_registrados']++;

                    continue;
                }

                /** @var IdentityLink|null $open */
                $open = $openLinks->get($studentId);
                $isRetry = false;

                if ($open !== null) {
                    $state = $this->linkState($open);

                    if ($state === self::VALID_LINK) {
                        $result['omitidos_vigentes']++;

                        continue;
                    }

                    if ($state === self::QUEUED) {
                        $result['ya_en_cola']++;

                        continue;
                    }

                    $isRetry = $state !== self::PENDING;
                    // Un enlace vencido queda VENCIDO; uno con error o en revisión, REVOCADO: deja de servir.
                    $open->estado = $state === self::PENDING ? IdentityLink::EXPIRED : IdentityLink::REVOKED;
                    $open->save();
                }

                // Si otro docente encoló al mismo estudiante en este instante, el índice único gana y no se duplica.
                $inserted = DB::table('enlace_registro_identidad')->insertOrIgnore([
                    'id_estudiante' => $studentId,
                    'id_grupo' => (int) $group->id_grupo,
                    'id_gestion_periodo' => $periodId,
                    'id_usuario_solicitante' => $teacherId,
                    'estado' => IdentityLink::PENDING,
                    'fecha_solicitud' => $now,
                ]);

                if ($inserted === 0) {
                    $result['omitidos_vigentes']++;
                } elseif ($isRetry) {
                    $result['reintentos']++;
                } else {
                    $result['encolados']++;
                }
            }

            if ($result['encolados'] + $result['reintentos'] === 0) {
                throw IdentityLinkRequestException::unavailable('No hay estudiantes pendientes de enlace en esta nómina.');
            }

            $this->audit->registrar(
                'CREAR',
                'enlace_registro_identidad',
                null,
                ['id_grupo' => (int) $group->id_grupo] + array_diff_key($result, ['ya_en_cola' => true]),
                $teacherId
            );

            return $result;
        });
    }

    /** El grupo es del docente, está activo y es del período vigente (CA-6). */
    private function ownGroup(int $groupId, string $teacherId): Group
    {
        $group = Group::query()->find($groupId);

        if ($group === null || (string) $group->id_usuario_docente !== $teacherId) {
            throw IdentityLinkRequestException::notOwner();
        }

        if ($group->estado !== RecordStatus::ACTIVE) {
            throw IdentityLinkRequestException::unavailable('El grupo no está activo.');
        }

        if ((int) $group->id_gestion_periodo !== $this->subjectCatalog->activePeriodId()) {
            throw IdentityLinkRequestException::unavailable('El grupo no pertenece al período académico vigente.');
        }

        return $group;
    }

    /** @return array<int, int> */
    private function rosterStudentIds(int $groupId): array
    {
        return DB::table('grupo_estudiante')
            ->where('id_grupo', $groupId)
            ->where('estado', RecordStatus::ACTIVE)
            ->orderBy('id_estudiante')
            ->pluck('id_estudiante')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Quienes ya registraron su identidad en el período: tienen un enlace USADO en él.
     *
     * @param array<int, int> $studentIds
     * @return array<int, bool>
     */
    private function registeredIds(array $studentIds, int $periodId): array
    {
        return IdentityLink::query()
            ->whereIn('id_estudiante', $studentIds)
            ->where('id_gestion_periodo', $periodId)
            ->where('estado', IdentityLink::USED)
            ->pluck('id_estudiante')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }

    /** @return array<int, array<string, string|bool|null>> */
    private function rosterRows(Group $group, string $teacherId): array
    {
        $studentIds = $this->rosterStudentIds((int) $group->id_grupo);
        $domain = (string) config('sciem.registro_identidad.dominio_correo');

        $students = Student::query()
            ->select(['id_estudiante', 'cod_sis', 'nombre', 'apellido_paterno', 'apellido_materno', 'correo_institucional'])
            ->whereIn('id_estudiante', $studentIds)
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombre')
            ->get();

        // Solo los enlaces del período del grupo: uno de un período anterior no cuenta.
        $links = IdentityLink::query()
            ->whereIn('id_estudiante', $studentIds)
            ->where('id_gestion_periodo', (int) $group->id_gestion_periodo)
            ->orderBy('id_enlace')
            ->get(['id_enlace', 'id_estudiante', 'id_usuario_solicitante', 'token_hash', 'estado', 'fecha_solicitud', 'fecha_envio', 'vence_en', 'fecha_uso'])
            ->groupBy('id_estudiante');

        return $students->map(function (Student $student) use ($links, $domain, $teacherId): array {
            /** @var Collection<int, IdentityLink> $own */
            $own = $links->get($student->id_estudiante, collect());
            $used = $own->first(fn (IdentityLink $link) => $link->estado === IdentityLink::USED);
            $open = $own->first(fn (IdentityLink $link) => in_array($link->estado, IdentityLink::OPEN, true));
            $latest = $open ?? $own->last();

            $state = $used !== null
                ? self::REGISTERED
                : ($open !== null ? $this->linkState($open) : self::PENDING);

            return [
                'id_estudiante' => (int) $student->id_estudiante,
                'cod_sis' => $student->cod_sis,
                'nombre_completo' => trim("{$student->apellido_paterno} {$student->apellido_materno}") . ', ' . $student->nombre,
                'correo_destino' => StudentEmail::for($student->correo_institucional, $student->cod_sis, $domain),
                'estado' => $state,
                'registrado_en' => $used !== null ? optional($used->fecha_uso)->toIso8601String() : null,
                'fecha_envio' => $latest !== null ? optional($latest->fecha_envio)->toIso8601String() : null,
                'vence_en' => $latest !== null ? optional($latest->vence_en)->toIso8601String() : null,
                'enlace_vencido' => $state === self::PENDING && $latest !== null && $latest->vence_en !== null,
                'solicitado_por_otro' => $open !== null && (string) $open->id_usuario_solicitante !== $teacherId,
            ];
        })->values()->all();
    }

    /** Estado que ve el docente para un enlace abierto. Un ENVIADO pasado de fecha vuelve a «Pendiente» (CA-7). */
    private function linkState(IdentityLink $link): string
    {
        switch ($link->estado) {
            case IdentityLink::SENT:
                return $link->vence_en !== null && $link->vence_en->isFuture() ? self::VALID_LINK : self::PENDING;
            case IdentityLink::PENDING:
                // Con token: el correo está saliendo ahora; si lleva más de revision_minutos, el envío se cortó.
                if ($link->token_hash === null) {
                    return self::QUEUED;
                }

                $limit = now()->subMinutes((int) config('sciem.registro_identidad.revision_minutos', 10));

                return $link->fecha_envio !== null && $link->fecha_envio->greaterThan($limit) ? self::QUEUED : self::NEEDS_REVIEW;
            case IdentityLink::SEND_ERROR:
                return self::SEND_ERROR;
            default:
                return self::NEEDS_REVIEW;
        }
    }
}
