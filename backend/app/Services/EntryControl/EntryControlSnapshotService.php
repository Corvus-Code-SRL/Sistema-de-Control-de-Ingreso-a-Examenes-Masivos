<?php

namespace App\Services\EntryControl;

use App\Models\Exam;
use App\Models\User;
use App\Services\Exams\Distribution\RoomDistributionReader;
use App\Services\Exams\ExamCollaboratorService;
use App\Services\Exams\ExamTimingService;
use App\Services\RiskCenter\Academic\RiskCenterQueryService;
use App\Support\Database\AccentInsensitiveSearch;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Estado operativo del control de ingreso, preparado en Redis antes de abrirlo. */
class EntryControlSnapshotService
{
    private const PREFIX = 'entry-control';

    public const UNASSIGNED_ROOM_MESSAGE = 'Asigne un ambiente a este auxiliar antes de abrir el control.';
    public const CONTROL_DENIED_MESSAGE = 'No tiene permiso para controlar este examen.';
    public const ROOM_NOT_IN_EXAM_MESSAGE = 'El ambiente no pertenece a este examen.';
    public const FOREIGN_ROOM_MESSAGE = 'No está habilitado para controlar en este ambiente.';

    private ExamTimingService $timing;
    private RiskCenterQueryService $riskCenter;
    private ExamCollaboratorService $collaborators;
    private RoomDistributionReader $distribution;
    private StudentCiRegistry $ciRegistry;

    public function __construct(
        ExamTimingService $timing,
        RiskCenterQueryService $riskCenter,
        ExamCollaboratorService $collaborators,
        RoomDistributionReader $distribution,
        StudentCiRegistry $ciRegistry
    ) {
        $this->timing = $timing;
        $this->riskCenter = $riskCenter;
        $this->collaborators = $collaborators;
        $this->distribution = $distribution;
        $this->ciRegistry = $ciRegistry;
    }

    public function stage(Exam $exam): string
    {
        $examId = (int) $exam->id_examen;
        $token = (string) Str::uuid();
        $expiresAt = $this->expirationFor($exam);

        $rooms = $this->rooms($examId);
        $membersByStudent = $this->memberships($examId);
        // HU-027: si el docente que invitó pidió la lista separada por grupo, cada grupo lleva su docente y el
        // estado del control cuenta los ingresos por grupo. La nómina es la misma.
        $groupsWithTeacher = $this->collaborators->listsByGroup($examId)
            ? $this->collaborators->examGroups($examId)
            : null;
        if ($groupsWithTeacher !== null) {
            $teacherByGroup = array_column($groupsWithTeacher, 'docente', 'id_grupo');
            foreach ($membersByStudent as &$membership) {
                $membership['docente'] = $teacherByGroup[$membership['id_grupo']] ?? null;
            }
            unset($membership);
        }
        $assignedRooms = $this->distribution->assignedRooms($examId);
        $entries = $this->entries($examId);
        $pendingReports = DB::table('reporte_estudiante')
            ->where('id_examen', $examId)
            ->where('origen', 'CONTROL_INGRESO')
            ->where('estado', 'PENDIENTE')
            ->get(['id_reporte_est', 'id_estudiante'])
            ->groupBy('id_estudiante');
        $risks = $this->riskCenter->summariesForSnapshot(array_keys($membersByStudent));
        $career = $this->careerName($exam);

        $controllers = [
            (string) $exam->id_usuario_docente => [
                'rol' => 'DOCENTE',
                'ambientes' => array_column($rooms, 'id_ambiente'),
            ],
        ];
        // HU-027: el colaborador que aceptó la invitación controla todos los ambientes, como el creador.
        $collaborators = DB::table('invitacion_examen as ie')
            ->join('usuario as u', 'u.id_usuario', '=', 'ie.id_docente_invitado')
            ->where('ie.id_examen', $examId)
            ->where('ie.estado', 'ACEPTADA')
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->pluck('ie.id_docente_invitado');
        foreach ($collaborators as $collaboratorId) {
            $controllers[(string) $collaboratorId] = [
                'rol' => 'DOCENTE',
                'ambientes' => array_column($rooms, 'id_ambiente'),
            ];
        }
        $auxiliaries = DB::table('examen_auxiliar as ea')
            ->join('usuario as u', 'u.id_usuario', '=', 'ea.id_usuario')
            ->where('ea.id_examen', $examId)
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->get(['ea.id_usuario', 'ea.id_ambiente', 'u.cod_sis', 'u.nombre', 'u.apellido_paterno', 'u.apellido_materno']);
        $unassigned = [];
        $assistantRecords = [];
        foreach ($auxiliaries as $auxiliary) {
            $roomId = $this->controlRoomOf($auxiliary->id_ambiente, $rooms);
            $assistantRecords[sha1((string) $auxiliary->cod_sis)] = [
                'cod_sis' => $auxiliary->cod_sis,
                'nombre_completo' => $this->assistantName($auxiliary),
                'ambiente_asignado' => collect($rooms)->firstWhere('id_ambiente', $roomId),
            ];

            if ($roomId === null) {
                $unassigned[] = (string) $auxiliary->id_usuario;
                continue;
            }

            $controllers[(string) $auxiliary->id_usuario] = [
                'rol' => 'AUXILIAR',
                'ambientes' => [$roomId],
            ];
        }

        $meta = [
            'id_examen' => $examId,
            'carrera' => $career,
            'lista_por_grupo' => $groupsWithTeacher !== null,
            'ambientes' => $rooms,
            'controladores' => $controllers,
            'auxiliares_sin_ambiente' => $unassigned,
            'control_cierra_en' => $this->timing->endsAt($exam)->toIso8601String(),
            'expira_en' => $expiresAt->toIso8601String(),
        ];

        $students = $this->students(array_keys($membersByStudent));
        $search = [];
        $values = [$this->key($examId, $token, 'meta') => $meta];
        foreach ($pendingReports as $studentId => $reports) {
            $values[$this->key($examId, $token, 'pending-report', (int) $studentId)] =
                $reports->pluck('id_reporte_est')->map(fn ($id) => (int) $id)->all();
        }
        foreach ($assistantRecords as $sisHash => $assistant) {
            $values[$this->key($examId, $token, 'assistant', $sisHash)] = $assistant;
        }

        foreach ($students as $student) {
            $studentId = (int) $student->id_estudiante;
            $group = $membersByStudent[$studentId] ?? null;
            $payload = $this->studentRecord(
                $student,
                $group,
                $entries[$studentId] ?? null,
                $this->displayRoom($rooms, $group, $entries[$studentId] ?? null, $assignedRooms[$studentId] ?? null),
                $risks[$studentId] ?? ['total' => 0, 'latest' => null],
                $group['carrera'] ?? $career
            );
            $fullName = $payload['estudiante']['nombre_completo'];

            $values[$this->key($examId, $token, 'student', $studentId)] = $payload;
            $values[$this->key($examId, $token, 'sis', sha1((string) $student->cod_sis))] = $studentId;

            if ($group !== null) {
                $search[] = [
                    'id_estudiante' => $studentId,
                    'cod_sis' => $student->cod_sis,
                    'nombre_completo' => $fullName,
                    'nombre_busqueda' => $this->normalizeName($fullName),
                ];
            }
        }

        usort($search, fn (array $left, array $right) => strcmp(
            $left['nombre_busqueda'],
            $right['nombre_busqueda']
        ));
        $values[$this->key($examId, $token, 'search')] = $search;
        $values[$this->key($examId, $token, 'status')] = $this->initialStatus(
            count($membersByStudent),
            $entries,
            $groupsWithTeacher,
            $membersByStudent
        );

        foreach (array_chunk($values, 500, true) as $chunk) {
            if (! $this->cache()->putMany($chunk, $expiresAt)) {
                throw new \RuntimeException('No se pudo escribir el snapshot del examen en Redis.');
            }
        }

        return $token;
    }

    public function activate(int $examId, string $token): void
    {
        $meta = $this->cache()->get($this->key($examId, $token, 'meta'));
        if (! is_array($meta)) {
            throw new \RuntimeException('No se pudo preparar el estado operativo del examen.');
        }

        if (! $this->cache()->put(
            $this->activeKey($examId),
            $token,
            Carbon::parse($meta['expira_en'])
        )) {
            throw new \RuntimeException('No se pudo activar el snapshot del examen.');
        }
    }

    public function ready(int $examId): bool
    {
        $token = $this->activeToken($examId);
        if ($token === null) {
            return false;
        }

        $meta = $this->cache()->get($this->key($examId, $token, 'meta'));

        return is_array($meta)
            && isset($meta['control_cierra_en'])
            && Carbon::now(config('sciem.zona_horaria'))->lessThan(Carbon::parse($meta['control_cierra_en']));
    }

    public function deactivate(int $examId): void
    {
        $this->cache()->forget($this->activeKey($examId));
    }

    public function roomFor(int $examId, User $actor, int $requestedRoomId): int
    {
        if ($actor->estado !== User::ESTADO_ACTIVO) {
            throw new AuthorizationException(self::CONTROL_DENIED_MESSAGE);
        }

        $meta = $this->meta($examId);
        $controller = $meta['controladores'][(string) $actor->id_usuario] ?? null;
        if ($controller === null) {
            throw $this->notAController($meta, $actor);
        }

        if (! in_array($requestedRoomId, $controller['ambientes'], true)) {
            throw new AuthorizationException(
                $controller['rol'] === 'DOCENTE'
                    ? self::ROOM_NOT_IN_EXAM_MESSAGE
                    : self::FOREIGN_ROOM_MESSAGE
            );
        }

        return $requestedRoomId;
    }

    /**
     * Suma a un auxiliar habilitado con el control ya abierto (HU-067): la foto se preparó antes de que existiera.
     * Sin foto activa no hace nada: la siguiente se construye desde PostgreSQL.
     */
    public function addAssistant(int $examId, User $assistant, int $roomId): void
    {
        $this->updateMeta($examId, function (array $meta, string $token) use ($examId, $assistant, $roomId): array {
            $meta['controladores'][(string) $assistant->id_usuario] = ['rol' => 'AUXILIAR', 'ambientes' => [$roomId]];
            $record = [
                'cod_sis' => $assistant->cod_sis,
                'nombre_completo' => $this->assistantName($assistant),
                'ambiente_asignado' => collect($meta['ambientes'])->firstWhere('id_ambiente', $roomId),
            ];
            $key = $this->key($examId, $token, 'assistant', sha1((string) $assistant->cod_sis));

            if (! $this->cache()->put($key, $record, Carbon::parse($meta['expira_en']))) {
                throw new \RuntimeException('No se pudo registrar al auxiliar en el estado del ingreso en Redis.');
            }

            return $meta;
        });
    }

    /** Retira de la foto activa a un auxiliar cuya cuenta se cerró. */
    public function removeAssistant(int $examId, User $assistant): void
    {
        $this->updateMeta($examId, function (array $meta, string $token) use ($examId, $assistant): array {
            unset($meta['controladores'][(string) $assistant->id_usuario]);
            $this->cache()->forget($this->key($examId, $token, 'assistant', sha1((string) $assistant->cod_sis)));

            return $meta;
        });
    }

    /** @param callable(array, string): array $change */
    private function updateMeta(int $examId, callable $change): void
    {
        $token = $this->activeToken($examId);
        if ($token === null) {
            return;
        }

        $this->cache()->lock($this->key($examId, $token, 'update-lock'), 5)->block(3, function () use (
            $examId, $token, $change
        ): void {
            $key = $this->key($examId, $token, 'meta');
            $meta = $this->cache()->get($key);
            if (! is_array($meta)) {
                return;
            }

            $meta = $change($meta, $token);

            if (! $this->cache()->put($key, $meta, Carbon::parse($meta['expira_en']))) {
                throw new \RuntimeException('No se pudo actualizar el estado del ingreso en Redis.');
            }
        });
    }

    private function assistantName(object $assistant): string
    {
        return trim(implode(' ', array_filter([
            $assistant->nombre,
            $assistant->apellido_paterno,
            $assistant->apellido_materno,
        ])));
    }

    public function assertCanControl(int $examId, User $actor): void
    {
        if ($actor->estado !== User::ESTADO_ACTIVO) {
            throw new AuthorizationException(self::CONTROL_DENIED_MESSAGE);
        }

        $meta = $this->meta($examId);
        if (! isset($meta['controladores'][(string) $actor->id_usuario])) {
            throw $this->notAController($meta, $actor);
        }
    }

    /**
     * Ambiente donde controla un auxiliar. Si el docente le asignó uno, es ese; si no y el
     * examen tiene un solo ambiente, controla ese. Se resuelve aquí y nunca se escribe en
     * examen_auxiliar. Con varios ambientes y sin asignación no controla (null).
     *
     * @param array<int, array{id_ambiente: int}> $rooms
     */
    public static function controlRoomOf(?int $assignedRoomId, array $rooms): ?int
    {
        if ($assignedRoomId !== null) {
            return (int) $assignedRoomId;
        }

        return count($rooms) === 1 ? (int) $rooms[0]['id_ambiente'] : null;
    }

    private function notAController(array $meta, User $actor): AuthorizationException
    {
        if (in_array((string) $actor->id_usuario, $meta['auxiliares_sin_ambiente'] ?? [], true)) {
            return new AuthorizationException(self::UNASSIGNED_ROOM_MESSAGE);
        }

        return new AuthorizationException(self::CONTROL_DENIED_MESSAGE);
    }

    public function studentBySis(int $examId, string $sis): ?array
    {
        $token = $this->activeTokenOrFail($examId);
        $studentId = $this->cache()->get($this->key($examId, $token, 'sis', sha1($sis)));

        return $studentId === null ? null : $this->studentById($examId, (int) $studentId, $token);
    }

    public function assistantBySis(int $examId, string $sis): ?array
    {
        $token = $this->activeTokenOrFail($examId);
        $assistant = $this->cache()->get($this->key($examId, $token, 'assistant', sha1($sis)));

        return is_array($assistant) ? $assistant : null;
    }

    public function studentById(int $examId, int $studentId, ?string $token = null): ?array
    {
        $token = $token ?? $this->activeTokenOrFail($examId);
        $student = $this->cache()->get($this->key($examId, $token, 'student', $studentId));

        return is_array($student) ? $student : null;
    }

    public function hasPendingReport(int $examId, int $studentId): bool
    {
        $token = $this->activeTokenOrFail($examId);

        return $this->cache()->get($this->key($examId, $token, 'pending-report', $studentId), []) !== [];
    }

    public function setPendingReport(int $examId, int $studentId, int $reportId, bool $pending): void
    {
        $token = $this->activeToken($examId);
        if ($token === null) {
            return;
        }

        $this->cache()->lock($this->key($examId, $token, 'update-lock'), 5)->block(3, function () use (
            $examId, $token, $studentId, $reportId, $pending
        ): void {
            $key = $this->key($examId, $token, 'pending-report', $studentId);
            $reports = $this->cache()->get($key, []);
            $reports = array_values(array_diff($reports, [$reportId]));
            if ($pending) {
                $reports[] = $reportId;
            }
            $meta = $this->cache()->get($this->key($examId, $token, 'meta'));
            if (is_array($meta)) {
                $this->cache()->put($key, $reports, Carbon::parse($meta['expira_en']));
            }
        });
    }

    public function search(int $examId, User $actor, string $name): array
    {
        $this->assertCanControl($examId, $actor);
        $token = $this->activeTokenOrFail($examId);
        $needle = $this->normalizeName($name);
        $matches = [];

        foreach ($this->cache()->get($this->key($examId, $token, 'search'), []) as $student) {
            if (mb_strpos($student['nombre_busqueda'], $needle) === false) {
                continue;
            }
            unset($student['nombre_busqueda']);
            $matches[] = $student;
            if (count($matches) === 5) {
                break;
            }
        }

        return $matches;
    }

    /** Sugerencias por prefijo del código SIS. El CI no se busca por prefijo: solo se compara de forma exacta. */
    public function searchBySisPrefix(int $examId, User $actor, string $prefix): array
    {
        $this->assertCanControl($examId, $actor);
        $token = $this->activeTokenOrFail($examId);
        $matches = array_values(array_filter(
            $this->cache()->get($this->key($examId, $token, 'search'), []),
            fn (array $student): bool => str_starts_with((string) $student['cod_sis'], $prefix)
        ));
        usort($matches, fn (array $left, array $right): int => strcmp($left['cod_sis'], $right['cod_sis']));

        return array_map(function (array $student): array {
            unset($student['nombre_busqueda']);

            return $student;
        }, array_slice($matches, 0, 5));
    }

    /** Normaliza ambos lados de la búsqueda de la misma forma que SubjectService. */
    private function normalizeName(string $name): string
    {
        return mb_strtolower(AccentInsensitiveSearch::normalize($name));
    }

    public function assignedRoomFor(int $examId, int $studentId): ?object
    {
        $student = $this->studentById($examId, $studentId);
        $room = $student['ambiente_asignado'] ?? null;

        return $room === null ? null : (object) $room;
    }

    public function currentStatus(int $examId, User $actor, ?string $clientVersion): array
    {
        $this->assertCanControl($examId, $actor);
        $token = $this->activeTokenOrFail($examId);
        $status = $this->cache()->get($this->key($examId, $token, 'status'));
        if (! is_array($status)) {
            throw new \RuntimeException('El estado operativo del examen no está disponible.');
        }

        if ($clientVersion !== null && $clientVersion === $status['version']) {
            return ['sin_cambios' => true, 'version' => $status['version']];
        }

        return $status;
    }

    public function markEntered(
        int $examId,
        int $studentId,
        int $roomId,
        User $actor,
        string $registeredAt,
        string $entryTime
    ): void {
        $token = $this->activeTokenOrFail($examId);

        $this->cache()->lock($this->key($examId, $token, 'update-lock'), 5)->block(3, function () use (
            $examId, $token, $studentId, $roomId, $actor, $registeredAt, $entryTime
        ): void {
            $meta = $this->cache()->get($this->key($examId, $token, 'meta'));
            $student = $this->studentById($examId, $studentId, $token);
            $status = $this->cache()->get($this->key($examId, $token, 'status'));
            if (! is_array($meta) || $student === null || ! is_array($status)) {
                throw new \RuntimeException('El estado operativo del examen está incompleto.');
            }

            $room = collect($meta['ambientes'])->firstWhere('id_ambiente', $roomId);
            $controllerName = trim($actor->nombre . ' ' . $actor->apellido_paterno);
            $student['ingreso_previo'] = [
                'registrado_en' => $registeredAt,
                'hora_ingreso' => $entryTime,
                'id_ambiente' => $roomId,
                'nro_aula' => $room['nro_aula'] ?? null,
                'controlador' => $controllerName,
            ];

            $groupId = $student['grupo']['id_grupo'] ?? null;
            $recent = [
                'id_estudiante' => $studentId,
                'id_grupo' => $groupId,
                'cod_sis' => $student['estudiante']['cod_sis'],
                'nombre' => $student['nombre'],
                'apellido_paterno' => $student['apellido_paterno'],
                'apellido_materno' => $student['apellido_materno'],
                'hora_ingreso' => $entryTime,
                'registrado_en' => $registeredAt,
                'nro_aula' => $room['nro_aula'] ?? null,
                'controlador_nombre' => $actor->nombre,
                'controlador_apellido' => $actor->apellido_paterno,
            ];

            $status['ingresados']++;
            $status['pendientes'] = max(0, $status['pendientes'] - 1);
            if (isset($status['por_grupo'])) {
                foreach ($status['por_grupo'] as &$groupStatus) {
                    if ($groupStatus['id_grupo'] === $groupId) {
                        $groupStatus['ingresados']++;
                    }
                }
                unset($groupStatus);
            }
            array_unshift($status['ultimos_ingresos'], $recent);
            $status['ultimos_ingresos'] = array_slice($status['ultimos_ingresos'], 0, 10);
            $status['version'] = (string) Str::uuid();
            $expiresAt = Carbon::parse($meta['expira_en']);

            if (! $this->cache()->putMany([
                $this->key($examId, $token, 'student', $studentId) => $student,
                $this->key($examId, $token, 'status') => $status,
            ], $expiresAt)) {
                throw new \RuntimeException('No se pudo actualizar el estado del ingreso en Redis.');
            }
        });
    }

    /**
     * Refleja un cambio de aula de un estudiante que ya ingresó, para que ambos controladores
     * vean el aula nueva. No altera los contadores: el estudiante sigue contando una sola vez.
     * Sin snapshot activo no hace nada; el siguiente se reconstruye desde PostgreSQL.
     */
    public function markRoomChanged(int $examId, int $studentId, int $roomId): void
    {
        $token = $this->activeToken($examId);
        if ($token === null) {
            return;
        }

        $this->cache()->lock($this->key($examId, $token, 'update-lock'), 5)->block(3, function () use (
            $examId, $token, $studentId, $roomId
        ): void {
            $meta = $this->cache()->get($this->key($examId, $token, 'meta'));
            $student = $this->studentById($examId, $studentId, $token);
            $status = $this->cache()->get($this->key($examId, $token, 'status'));
            $room = is_array($meta) ? collect($meta['ambientes'])->firstWhere('id_ambiente', $roomId) : null;
            if ($room === null || $student === null || ! is_array($status) || $student['ingreso_previo'] === null) {
                throw new \RuntimeException('El estado operativo del examen está incompleto.');
            }

            $student['ingreso_previo']['id_ambiente'] = $roomId;
            $student['ingreso_previo']['nro_aula'] = $room['nro_aula'];
            $status['ultimos_ingresos'] = array_map(
                fn (array $recent): array => (int) $recent['id_estudiante'] === $studentId
                    ? array_merge($recent, ['nro_aula' => $room['nro_aula']])
                    : $recent,
                $status['ultimos_ingresos']
            );
            $status['version'] = (string) Str::uuid();

            if (! $this->cache()->putMany([
                $this->key($examId, $token, 'student', $studentId) => $student,
                $this->key($examId, $token, 'status') => $status,
            ], Carbon::parse($meta['expira_en']))) {
                throw new \RuntimeException('No se pudo actualizar el estado del ingreso en Redis.');
            }
        });
    }

    /**
     * Actualiza los antecedentes de un estudiante en los snapshots activos donde figura (HU-062): una
     * rectificación de la Central de Riesgo cambia el tipo de falta que se le muestra al controlador.
     * Sin snapshot activo no hace nada: el siguiente se reconstruye desde PostgreSQL.
     *
     * @return int cuántos snapshots se actualizaron
     */
    public function refreshBackground(int $studentId): int
    {
        return $this->updateStudentRecords($studentId, function (array $student) use ($studentId): array {
            $student['antecedentes'] = $this->riskCenter->summariesForSnapshot([$studentId])[$studentId]
                ?? ['total' => 0, 'latest' => null];

            return $student;
        });
    }

    /**
     * Actualiza si el estudiante tiene CI registrado (ci_pendiente) en los snapshots activos donde figura
     * (HU-069): al registrar su identidad, el control de ingreso lo ve sin esperar a reabrir el control. Solo
     * cambia el indicador; la huella nunca entra al snapshot.
     *
     * @return int cuántos snapshots se actualizaron
     */
    public function refreshIdentity(int $studentId): int
    {
        $pending = $this->ciRegistry->fingerprintOf($studentId) === null;

        return $this->updateStudentRecords($studentId, function (array $student) use ($pending): array {
            $student['estudiante']['ci_pendiente'] = $pending;

            return $student;
        });
    }

    /**
     * Aplica un cambio al registro de un estudiante en cada snapshot activo de un examen abierto donde figura
     * (por grupo o como excepcional). Conserva la expiración del snapshot y renueva la versión del estado para
     * que los clientes lo relean.
     *
     * @param callable(array): array $change recibe el registro del snapshot y devuelve el nuevo
     * @return int cuántos snapshots se actualizaron
     */
    private function updateStudentRecords(int $studentId, callable $change): int
    {
        $rosterExamIds = CloseOrdinaryEntryService::constrainToOpen(
            DB::table('grupo_estudiante as gs')
                ->join('grupo_examen as gx', 'gx.id_grupo', '=', 'gs.id_grupo')
                ->join('examen as e', 'e.id_examen', '=', 'gx.id_examen')
                ->where('gs.id_estudiante', $studentId),
            'e.'
        )->distinct()->pluck('gx.id_examen');
        $exceptionalExamIds = CloseOrdinaryEntryService::constrainToOpen(
            DB::table('examen_estudiante as ee')
                ->join('examen as e', 'e.id_examen', '=', 'ee.id_examen')
                ->where('ee.id_estudiante', $studentId)
                ->where('ee.es_excepcional', true),
            'e.'
        )->distinct()->pluck('ee.id_examen');
        $examIds = $rosterExamIds->merge($exceptionalExamIds)->unique()->values();

        $refreshed = 0;
        foreach ($examIds as $examId) {
            $examId = (int) $examId;
            $token = $this->activeToken($examId);
            if ($token === null) {
                continue;
            }

            $this->cache()->lock($this->key($examId, $token, 'update-lock'), 5)->block(3, function () use (
                $examId, $token, $studentId, $change, &$refreshed
            ): void {
                $meta = $this->cache()->get($this->key($examId, $token, 'meta'));
                $student = $this->studentById($examId, $studentId, $token);
                if (! is_array($meta) || $student === null) {
                    return;
                }

                $values = [$this->key($examId, $token, 'student', $studentId) => $change($student)];

                $status = $this->cache()->get($this->key($examId, $token, 'status'));
                if (is_array($status)) {
                    $status['version'] = (string) Str::uuid();
                    $values[$this->key($examId, $token, 'status')] = $status;
                }

                if (! $this->cache()->putMany($values, Carbon::parse($meta['expira_en']))) {
                    throw new \RuntimeException('No se pudo actualizar el registro del estudiante en Redis.');
                }
                $refreshed++;
            });
        }

        return $refreshed;
    }

    private function meta(int $examId): array
    {
        $token = $this->activeTokenOrFail($examId);
        $meta = $this->cache()->get($this->key($examId, $token, 'meta'));
        if (! is_array($meta)) {
            abort(409, 'El control de ingreso del examen no está abierto.');
        }

        if (! isset($meta['control_cierra_en'])
            || Carbon::now(config('sciem.zona_horaria'))->greaterThanOrEqualTo(
                Carbon::parse($meta['control_cierra_en'])
            )) {
            abort(409, 'El tiempo de control de ingreso del examen ya terminó.');
        }

        return $meta;
    }

    private function activeTokenOrFail(int $examId): string
    {
        $token = $this->activeToken($examId);
        if ($token === null) {
            abort(409, 'El control de ingreso del examen no está abierto.');
        }

        return $token;
    }

    private function activeToken(int $examId): ?string
    {
        $token = $this->cache()->get($this->activeKey($examId));
        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * @param array<int, array{id_grupo: int, num_grupo: string, docente: string|null}>|null $groups grupos con su
     *     docente si la lista va separada por grupo (HU-027); null si va junta
     * @param array<int, array{id_grupo: int}> $membersByStudent
     */
    private function initialStatus(
        int $total,
        array $entries,
        ?array $groups = null,
        array $membersByStudent = []
    ): array {
        $entered = collect($entries)
            ->filter(fn (array $entry) => $entry['ingreso_previo'] !== null)
            ->sortByDesc(fn (array $entry) => $entry['ingreso_previo']['registrado_en'] ?? '')
            ->values();

        $recent = $entered->take(10)->map(function (array $entry) use ($membersByStudent) {
            $line = $entry['reciente'];
            $line['id_grupo'] = $membersByStudent[(int) $line['id_estudiante']]['id_grupo'] ?? null;

            return $line;
        });

        $status = [
            'ingresados' => $entered->count(),
            'pendientes' => max(0, $total - $entered->count()),
            'total' => $total,
            'ultimos_ingresos' => $recent->values()->all(),
            'version' => (string) Str::uuid(),
        ];

        if ($groups !== null) {
            $status['por_grupo'] = array_map(function (array $group) use ($entries, $membersByStudent) {
                $members = array_keys(array_filter(
                    $membersByStudent,
                    fn (array $membership) => $membership['id_grupo'] === $group['id_grupo']
                ));
                $enteredCount = count(array_filter(
                    $members,
                    fn (int $studentId) => ($entries[$studentId]['ingreso_previo'] ?? null) !== null
                ));

                return $group + ['total' => count($members), 'ingresados' => $enteredCount];
            }, $groups);
        }

        return $status;
    }

    /**
     * Registro de verificación de un estudiante de la nómina, armado desde PostgreSQL con
     * las mismas piezas que stage() guarda en Redis. Lo usa el ingreso con retraso
     * (HU-037), cuando el snapshot ya no está activo. Null si no pertenece al examen.
     *
     * @return array{
     *     estudiante: array{id_estudiante: int, cod_sis: string, ci_pendiente: bool,
     *         nombre_completo: string, carrera: string|null, foto_url: string|null},
     *     nombre: string, apellido_paterno: string|null, apellido_materno: string|null,
     *     grupo: array{id_grupo: int, num_grupo: string},
     *     estado_habilitacion: string|null,
     *     ambiente_asignado: array{id_ambiente: int, nro_aula: string}|null,
     *     antecedentes: array{total: int, latest: array{tipo_falta: string, fecha_registro: string}|null},
     *     ingreso_previo: array{registrado_en: string|null, hora_ingreso: string|null,
     *         id_ambiente: int|null, nro_aula: string|null, controlador: string}|null
     * }|null
     */
    public function recordFor(Exam $exam, int $studentId): ?array
    {
        $examId = (int) $exam->id_examen;
        $membersByStudent = $this->memberships($examId);
        $student = isset($membersByStudent[$studentId]) ? $this->students([$studentId])->first() : null;

        if ($student === null) {
            return null;
        }

        $rooms = $this->rooms($examId);
        $assignedRooms = $this->distribution->assignedRooms($examId);
        $entry = $this->entries($examId, $studentId)[$studentId] ?? null;

        return $this->studentRecord(
            $student,
            $membersByStudent[$studentId],
            $entry,
            $this->displayRoom($rooms, $membersByStudent[$studentId], $entry, $assignedRooms[$studentId] ?? null),
            $this->riskCenter->summariesForSnapshot([$studentId])[$studentId] ?? ['total' => 0, 'latest' => null],
            $membersByStudent[$studentId]['carrera'] ?? $this->careerName($exam)
        );
    }

    /**
     * HU-023: suma a un estudiante excepcional al snapshot activo sin reconstruirlo, igual que markEntered()
     * actualiza uno ya existente. Sin snapshot activo no hace nada: el siguiente se arma desde PostgreSQL.
     * Es idempotente: si el estudiante ya está en el snapshot, no lo cuenta otra vez.
     */
    public function addStudent(Exam $exam, int $studentId): void
    {
        $examId = (int) $exam->id_examen;
        $token = $this->activeToken($examId);
        if ($token === null) {
            return;
        }

        $this->cache()->lock($this->key($examId, $token, 'update-lock'), 5)->block(3, function () use (
            $exam, $examId, $token, $studentId
        ): void {
            $meta = $this->cache()->get($this->key($examId, $token, 'meta'));
            $status = $this->cache()->get($this->key($examId, $token, 'status'));
            $search = $this->cache()->get($this->key($examId, $token, 'search'));
            $record = $this->recordFor($exam, $studentId);
            $student = $this->students([$studentId])->first();
            if (! is_array($meta) || ! is_array($status) || ! is_array($search) || $record === null
                || $student === null) {
                throw new \RuntimeException('El estado operativo del examen está incompleto.');
            }

            if ($this->cache()->has($this->key($examId, $token, 'student', $studentId))) {
                return;
            }

            $groupId = $record['grupo']['id_grupo'] ?? null;
            $status['total']++;
            $status['pendientes']++;
            if (isset($status['por_grupo'])) {
                foreach ($status['por_grupo'] as &$groupStatus) {
                    if ($groupStatus['id_grupo'] === $groupId) {
                        $groupStatus['total']++;
                    }
                }
                unset($groupStatus);
            }
            $status['version'] = (string) Str::uuid();

            $search[] = [
                'id_estudiante' => $studentId,
                'cod_sis' => $student->cod_sis,
                'nombre_completo' => $record['estudiante']['nombre_completo'],
                'nombre_busqueda' => $this->normalizeName($record['estudiante']['nombre_completo']),
            ];
            usort($search, fn (array $left, array $right) => strcmp(
                $left['nombre_busqueda'],
                $right['nombre_busqueda']
            ));

            $values = [
                $this->key($examId, $token, 'student', $studentId) => $record,
                $this->key($examId, $token, 'sis', sha1((string) $student->cod_sis)) => $studentId,
                $this->key($examId, $token, 'search') => $search,
                $this->key($examId, $token, 'status') => $status,
            ];

            if (! $this->cache()->putMany($values, Carbon::parse($meta['expira_en']))) {
                throw new \RuntimeException('No se pudo agregar al estudiante al estado del ingreso en Redis.');
            }
        });
    }

    /**
     * Aula con la que se muestra a un estudiante. Al excepcional se le respeta el aula que eligió el docente
     * al registrarlo; a los demás, la de la distribución guardada, si existe.
     *
     * @param array<int, array{id_ambiente: int, nro_aula: string, capacidad: int}> $rooms
     * @param array<string, mixed>|null $group
     * @param array<string, mixed>|null $entry
     * @param array{id_ambiente: int, nro_aula: string}|null $assigned
     */
    private function displayRoom(array $rooms, ?array $group, ?array $entry, ?array $assigned): ?array
    {
        $roomId = ($group['motivo_excepcional'] ?? null) === null ? null : ($entry['id_ambiente_asignado'] ?? null);
        if ($roomId !== null) {
            foreach ($rooms as $room) {
                if ((int) $room['id_ambiente'] === (int) $roomId) {
                    return $room;
                }
            }
        }

        return $assigned;
    }

    /** @return array<int, array{id_ambiente: int, nro_aula: string, capacidad: int}> */
    private function rooms(int $examId): array
    {
        return DB::table('examen_ambiente as ea')
            ->join('ambiente as a', 'a.id_ambiente', '=', 'ea.id_ambiente')
            ->where('ea.id_examen', $examId)
            ->orderBy('ea.id_ambiente')
            ->get(['ea.id_ambiente', 'a.nro_aula', 'a.capacidad'])
            ->map(fn ($room) => [
                'id_ambiente' => (int) $room->id_ambiente,
                'nro_aula' => $room->nro_aula,
                'capacidad' => (int) $room->capacidad,
            ])->all();
    }

    /**
     * Grupo de cada estudiante de la nómina: el menor de los grupos del examen en que está inscrito.
     *
     * @return array<int, array{id_grupo: int, num_grupo: string, carrera: string}>
     */
    private function memberships(int $examId): array
    {
        $memberships = DB::table('grupo_estudiante as gs')
            ->join('grupo_examen as gx', 'gx.id_grupo', '=', 'gs.id_grupo')
            ->join('grupo as g', 'g.id_grupo', '=', 'gs.id_grupo')
            ->join('carrera as c', 'c.id_carrera', '=', DB::raw('COALESCE(gs.id_carrera, g.id_carrera)'))
            ->where('gx.id_examen', $examId)
            ->orderBy('gs.id_estudiante')
            ->orderBy('gs.id_grupo')
            ->get(['gs.id_estudiante', 'gs.id_grupo', 'g.num_grupo', 'c.nombre as carrera']);

        $membersByStudent = [];
        foreach ($memberships as $membership) {
            $studentId = (int) $membership->id_estudiante;
            if (! isset($membersByStudent[$studentId])) {
                $membersByStudent[$studentId] = [
                    'id_grupo' => (int) $membership->id_grupo,
                    'num_grupo' => $membership->num_grupo,
                    'carrera' => $membership->carrera,
                ];
            }
        }

        // HU-023: los excepcionales solo existen en la lista de este examen; si ya figuran en la nómina, esta
        // prevalece.
        $exceptionals = DB::table('examen_estudiante as ee')
            ->join('grupo as g', 'g.id_grupo', '=', 'ee.id_grupo_excepcional')
            ->join('carrera as c', 'c.id_carrera', '=', 'ee.id_carrera_excepcional')
            ->where('ee.id_examen', $examId)
            ->where('ee.es_excepcional', true)
            ->orderBy('ee.id_estudiante')
            ->get([
                'ee.id_estudiante',
                'ee.id_grupo_excepcional as id_grupo',
                'g.num_grupo',
                'c.nombre as carrera',
                'ee.motivo_excepcional',
            ]);

        foreach ($exceptionals as $exceptional) {
            $studentId = (int) $exceptional->id_estudiante;
            if (! isset($membersByStudent[$studentId])) {
                $membersByStudent[$studentId] = [
                    'id_grupo' => (int) $exceptional->id_grupo,
                    'num_grupo' => $exceptional->num_grupo,
                    'carrera' => $exceptional->carrera,
                    'motivo_excepcional' => $exceptional->motivo_excepcional,
                ];
            }
        }

        return $membersByStudent;
    }

    /** @param array<int, int> $studentIds */
    private function students(array $studentIds): Collection
    {
        $fingerprints = $this->ciRegistry->fingerprintsOf($studentIds);

        return DB::table('estudiante')
            ->whereIn('id_estudiante', $studentIds)
            ->orderBy('id_estudiante')
            ->get()
            ->each(function (object $student) use ($fingerprints): void {
                $student->ci_pendiente = ! isset($fingerprints[(int) $student->id_estudiante]);
            });
    }

    private function careerName(Exam $exam): ?string
    {
        return DB::table('carrera')->where('id_carrera', $exam->id_carrera)->value('nombre');
    }

    /**
     * @param array{id_grupo: int, num_grupo: string}|null $group
     * @param array{
     *     estado_habilitacion: string,
     *     ingreso_previo: array{registrado_en: string|null, hora_ingreso: string|null,
     *         id_ambiente: int|null, nro_aula: string|null, controlador: string}|null,
     *     reciente: array{id_estudiante: int, cod_sis: string, nombre: string, apellido_paterno: string|null,
     *         apellido_materno: string|null, hora_ingreso: string|null, registrado_en: string|null,
     *         nro_aula: string|null, controlador_nombre: string|null, controlador_apellido: string|null}|null
     * }|null $entry
     * @param array{id_ambiente: int, nro_aula: string}|null $assignedRoom
     * @param array{total: int, latest: array{tipo_falta: string, fecha_registro: string}|null} $risk
     */
    private function studentRecord(
        object $student,
        ?array $group,
        ?array $entry,
        ?array $assignedRoom,
        array $risk,
        ?string $career
    ): array {
        return [
            'estudiante' => [
                'id_estudiante' => (int) $student->id_estudiante,
                'cod_sis' => $student->cod_sis,
                'ci_pendiente' => $student->ci_pendiente,
                'nombre_completo' => trim(
                    $student->nombre . ' ' . $student->apellido_paterno . ' ' . $student->apellido_materno
                ),
                'carrera' => $career,
                'foto_url' => $student->foto_url,
            ],
            'nombre' => $student->nombre,
            'apellido_paterno' => $student->apellido_paterno,
            'apellido_materno' => $student->apellido_materno,
            'grupo' => $group === null ? null : array_diff_key($group, ['motivo_excepcional' => true]),
            'es_excepcional' => ($group['motivo_excepcional'] ?? null) !== null,
            'motivo_excepcional' => $group['motivo_excepcional'] ?? null,
            'estado_habilitacion' => $entry['estado_habilitacion'] ?? null,
            'observacion' => $entry['observacion'] ?? null,
            'ambiente_asignado' => $assignedRoom,
            'antecedentes' => $risk,
            'ingreso_previo' => $entry['ingreso_previo'] ?? null,
        ];
    }

    private function entries(int $examId, ?int $studentId = null): array
    {
        // Un estudiante puede estar en varios grupos del examen. Tomamos el
        // de menor id_grupo (misma semántica que memberships() y expected()).
        // distinctOn() no existe en el Query Builder de Laravel 8, así que
        // lo resolvemos con una subquery de MIN(id_grupo) por estudiante.
        $minGroupPerStudent = DB::table('grupo_estudiante as gs2')
            ->join('grupo_examen as gx2', 'gx2.id_grupo', '=', 'gs2.id_grupo')
            ->where('gx2.id_examen', $examId)
            ->groupBy('gs2.id_estudiante')
            ->selectRaw('gs2.id_estudiante, MIN(gs2.id_grupo) AS id_grupo');

        // La nómina parte de grupo_estudiante: ee puede no existir, así que el id sale de la tabla de origen.
        $entryColumns = fn (string $studentColumn): array => [
            $studentColumn,
            DB::raw("COALESCE(ee.estado_habilitacion, 'HABILITADO') as estado_habilitacion"),
            'ee.observacion',
            DB::raw("COALESCE(ee.estado_ingreso, 'NO_INGRESO') as estado_ingreso"),
            'ee.hora_ingreso',
            'ee.registrado_en',
            'ee.id_ambiente',
            'a.nro_aula',
            'est.cod_sis',
            'est.nombre',
            'est.apellido_paterno',
            'est.apellido_materno',
            'u.nombre as controlador_nombre',
            'u.apellido_paterno as controlador_apellido',
        ];

        $rosterEntries = DB::table('grupo_estudiante as gs')
            ->join('grupo_examen as gx', 'gx.id_grupo', '=', 'gs.id_grupo')
            ->join('estudiante as est', 'est.id_estudiante', '=', 'gs.id_estudiante')
            ->joinSub($minGroupPerStudent, 'mg', function ($join): void {
                $join->on('mg.id_estudiante', '=', 'gs.id_estudiante')
                    ->on('mg.id_grupo', '=', 'gs.id_grupo');
            })
            ->leftJoin('examen_estudiante as ee', function ($join) use ($examId): void {
                $join->on('ee.id_estudiante', '=', 'gs.id_estudiante')
                    ->where('ee.id_examen', '=', $examId);
            })
            ->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'ee.id_ambiente')
            ->leftJoin('usuario as u', 'u.id_usuario', '=', 'ee.id_usuario_controlador')
            ->where('gx.id_examen', $examId)
            ->when($studentId !== null, fn ($query) => $query->where('gs.id_estudiante', $studentId))
            ->orderBy('gs.id_estudiante')
            ->get($entryColumns('gs.id_estudiante'));

        $exceptionalEntries = DB::table('examen_estudiante as ee')
            ->join('estudiante as est', 'est.id_estudiante', '=', 'ee.id_estudiante')
            ->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'ee.id_ambiente')
            ->leftJoin('usuario as u', 'u.id_usuario', '=', 'ee.id_usuario_controlador')
            ->where('ee.id_examen', $examId)
            ->where('ee.es_excepcional', true)
            ->when($studentId !== null, fn ($query) => $query->where('ee.id_estudiante', $studentId))
            ->get($entryColumns('ee.id_estudiante'));

        // La nómina se agrega al final para que prevalezca si el estudiante figura en ambas.
        return $exceptionalEntries->concat($rosterEntries)
            ->mapWithKeys(function ($entry): array {
                $realEntry = in_array($entry->estado_ingreso, ['INGRESO', 'CON_RETRASO'], true);
                $previous = $realEntry ? [
                    'registrado_en' => $entry->registrado_en,
                    'hora_ingreso' => $entry->hora_ingreso,
                    'id_ambiente' => $entry->id_ambiente === null ? null : (int) $entry->id_ambiente,
                    'nro_aula' => $entry->nro_aula,
                    'controlador' => trim(
                        ($entry->controlador_nombre ?? '') . ' ' . ($entry->controlador_apellido ?? '')
                    ),
                ] : null;

                return [(int) $entry->id_estudiante => [
                    'id_ambiente_asignado' => $entry->id_ambiente === null ? null : (int) $entry->id_ambiente,
                    'estado_habilitacion' => $entry->estado_habilitacion,
                    'observacion' => $entry->observacion,
                    'ingreso_previo' => $previous,
                    'reciente' => $realEntry ? [
                        'id_estudiante' => (int) $entry->id_estudiante,
                        'cod_sis' => $entry->cod_sis,
                        'nombre' => $entry->nombre,
                        'apellido_paterno' => $entry->apellido_paterno,
                        'apellido_materno' => $entry->apellido_materno,
                        'hora_ingreso' => $entry->hora_ingreso,
                        'registrado_en' => $entry->registrado_en,
                        'nro_aula' => $entry->nro_aula,
                        'controlador_nombre' => $entry->controlador_nombre,
                        'controlador_apellido' => $entry->controlador_apellido,
                    ] : null,
                ]];
            })->all();
    }

    private function expirationFor(Exam $exam): Carbon
    {
        $timezone = config('sciem.zona_horaria');
        $expiresAt = $this->timing->finishesAutomaticallyAt($exam);

        return $expiresAt->isFuture() ? $expiresAt : Carbon::now($timezone)->addHours(2);
    }

    private function cache(): Repository
    {
        return Cache::store(config('sciem.entry_control_cache_store', 'redis'));
    }

    private function activeKey(int $examId): string
    {
        return self::PREFIX . ":{$examId}:active";
    }

    private function key(int $examId, string $token, string ...$segments): string
    {
        return self::PREFIX . ":{$examId}:{$token}:" . implode(':', $segments);
    }
}
