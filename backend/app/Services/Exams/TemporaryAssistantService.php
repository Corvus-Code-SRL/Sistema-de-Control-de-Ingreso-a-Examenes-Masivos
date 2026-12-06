<?php

namespace App\Services\Exams;

use App\Exceptions\Exams\TemporaryAssistantEndedException;
use App\Exceptions\Exams\TemporaryAssistantExamStateException;
use App\Exceptions\Exams\TemporaryAssistantNotFoundException;
use App\Exceptions\Exams\TemporaryAssistantOwnershipException;
use App\Exceptions\Security\GuestCodesExhaustedException;
use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Models\Role;
use App\Models\Session;
use App\Models\TemporaryAssistant;
use App\Models\User;
use App\Rules\ValidCi;
use App\Services\EntryControl\EntryControlSnapshotService;
use App\Services\Security\AccessCodeGenerator;
use App\Services\Security\AuditLogService;
use App\Services\Security\SessionRegistry;
use App\Services\Security\TemporaryAssistantLifetime;
use App\Services\Security\UserRoleService;
use App\Support\GeneratedPassword;
use App\Support\Identity\CiFingerprint;
use App\Support\SisCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Auxiliares temporales de un examen (HU-067): el docente dueño crea una cuenta que solo sirve en ese examen y se
 * vence al terminar su día.
 *
 * Es una excepción acotada a «solo el Administrador crea cuentas»: una cuenta por persona, de un solo examen, de un
 * solo día. Solo el docente que creó el examen opera (un colaborador no), y solo mientras el examen está programado
 * o en curso. La contraseña generada se devuelve una vez, al crear o regenerar: nunca se guarda en claro ni llega a
 * la bitácora.
 */
class TemporaryAssistantService
{
    private const OPERABLE_STATES = [Exam::PROGRAMADO, Exam::EN_CURSO];

    private AuditLogService $auditLog;
    private AccessCodeGenerator $codes;
    private TemporaryAssistantLifetime $lifetime;
    private UserRoleService $roles;
    private CiFingerprint $fingerprint;
    private SessionRegistry $sessions;
    private EntryControlSnapshotService $snapshots;

    public function __construct(
        AuditLogService $auditLog,
        AccessCodeGenerator $codes,
        TemporaryAssistantLifetime $lifetime,
        UserRoleService $roles,
        CiFingerprint $fingerprint,
        SessionRegistry $sessions,
        EntryControlSnapshotService $snapshots
    ) {
        $this->snapshots = $snapshots;
        $this->auditLog = $auditLog;
        $this->codes = $codes;
        $this->lifetime = $lifetime;
        $this->roles = $roles;
        $this->fingerprint = $fingerprint;
        $this->sessions = $sessions;
    }

    /**
     * Crea la cuenta, su rol, su habilitación en el examen y su ambiente.
     *
     * Con un solo ambiente en el examen se asigna ese; con varios, el docente debe elegir uno de ellos. Un CI no se
     * repite entre los auxiliares temporales vigentes del examen.
     *
     * @param  array{nombre: string, apellidos: string, ci: string, telefono?: ?string, id_ambiente?: ?int}  $data
     * @return array{usuario: User, perfil: TemporaryAssistant, id_ambiente: int, contrasenia: string}
     */
    public function create(Exam $exam, array $data, string $teacherId): array
    {
        $created = DB::transaction(function () use ($exam, $data, $teacherId): array {
            $exam = $this->lockOperableExam($exam, $teacherId);
            $classroomId = $this->resolveClassroom($exam, $data['id_ambiente'] ?? null);

            $fingerprint = $this->fingerprintOf($data['ci']);
            $this->assertCiIsFree((int) $exam->id_examen, $fingerprint);

            $password = GeneratedPassword::make();
            $user = $this->createAccount($data, $password);

            $this->roles->assignInitialRole(
                $user,
                Role::where('nombre_rol', Role::AUXILIAR_TEMPORAL)->firstOrFail(),
                $teacherId
            );

            DB::table('examen_auxiliar')->insert([
                'id_examen' => $exam->id_examen,
                'id_usuario' => $user->id_usuario,
                'id_usuario_docente_habilita' => $teacherId,
                'fecha_habilitacion' => now(),
                'id_ambiente' => $classroomId,
                'tipo' => ExamAssistant::TYPE_TEMPORARY,
            ]);

            $profile = TemporaryAssistant::create([
                'id_usuario' => $user->id_usuario,
                'id_examen' => $exam->id_examen,
                'ci_hmac' => $fingerprint,
                'telefono' => $data['telefono'] ?? null,
            ]);

            $this->auditLog->registrar(
                'CREAR_AUXILIAR_TEMPORAL',
                'auxiliar_temporal',
                null,
                $this->createdAuditValues($profile, $user, $classroomId),
                $teacherId
            );

            return [
                'usuario' => $user,
                'perfil' => $profile,
                'id_ambiente' => $classroomId,
                'contrasenia' => $password,
            ];
        });

        // Con el control ya abierto, la foto de Redis no lo conoce. Un fallo de Redis no puede perder la cuenta ni
        // su contraseña, que solo se muestra en esta respuesta.
        rescue(fn () => $this->snapshots->addAssistant(
            (int) $created['perfil']->id_examen,
            $created['usuario'],
            $created['id_ambiente']
        ));

        return $created;
    }

    /**
     * Genera una contraseña nueva: la anterior y las sesiones abiertas dejan de servir (REVOCADA).
     *
     * @return array{usuario: User, perfil: TemporaryAssistant, contrasenia: string}
     */
    public function regenerate(Exam $exam, string $userId, string $teacherId): array
    {
        return DB::transaction(function () use ($exam, $userId, $teacherId): array {
            [$user, $profile] = $this->lockActiveAccount($exam, $userId, $teacherId);

            $password = GeneratedPassword::make();

            $user->forceFill(['contrasenia' => Hash::make($password), 'debe_cambiar_contrasenia' => false])->save();
            $this->sessions->closeAll($user, Session::REVOKED);
            $user->tokens()->delete();

            $this->auditLog->registrar(
                'REGENERAR_CLAVE_AUXILIAR_TEMPORAL',
                'auxiliar_temporal',
                null,
                ['id_usuario' => $user->id_usuario, 'id_examen' => (int) $profile->id_examen, 'regenerada' => true],
                $teacherId
            );

            return ['usuario' => $user, 'perfil' => $profile, 'contrasenia' => $password];
        });
    }

    /** Desactiva la cuenta antes de su vencimiento: pierde el acceso de inmediato y no se reactiva. */
    public function deactivate(Exam $exam, string $userId, string $teacherId): TemporaryAssistant
    {
        return DB::transaction(function () use ($exam, $userId, $teacherId): TemporaryAssistant {
            [, $profile] = $this->lockActiveAccount($exam, $userId, $teacherId);

            $this->lifetime->close($userId, TemporaryAssistant::END_DEACTIVATED, $teacherId);

            return $profile->refresh();
        });
    }

    /**
     * Cierra las cuentas vigentes de un examen que se cancela. Corre dentro de la transacción de la cancelación.
     *
     * @return int cuántas cuentas cerró
     */
    public function closeForExam(Exam $exam, string $actorId): int
    {
        $userIds = TemporaryAssistant::query()
            ->where('id_examen', $exam->id_examen)
            ->whereNull('fecha_fin')
            ->orderBy('id_usuario')
            ->pluck('id_usuario');

        $closed = 0;

        foreach ($userIds as $userId) {
            if ($this->lifetime->close((string) $userId, TemporaryAssistant::END_EXAM_CANCELLED, $actorId)) {
                $closed++;
            }
        }

        return $closed;
    }

    /** Examen bloqueado, del docente que opera y todavía programado o en curso. */
    private function lockOperableExam(Exam $exam, string $teacherId): Exam
    {
        $exam = Exam::query()->whereKey($exam->id_examen)->lockForUpdate()->firstOrFail();

        if ((string) $exam->id_usuario_docente !== $teacherId) {
            throw new TemporaryAssistantOwnershipException();
        }

        if (! in_array($exam->estado, self::OPERABLE_STATES, true)) {
            throw new TemporaryAssistantExamStateException();
        }

        return $exam;
    }

    /**
     * Cuenta y perfil bloqueados, de este examen y todavía vigentes. Orden de bloqueos: cuenta y luego examen, como
     * en la habilitación y la edición de auxiliares.
     *
     * @return array{0: User, 1: TemporaryAssistant}
     */
    private function lockActiveAccount(Exam $exam, string $userId, string $teacherId): array
    {
        $user = User::query()->whereKey($userId)->lockForUpdate()->first();
        $exam = $this->lockOperableExam($exam, $teacherId);

        $profile = TemporaryAssistant::query()->whereKey($userId)->lockForUpdate()->first();

        if ($user === null || $profile === null || (int) $profile->id_examen !== (int) $exam->id_examen) {
            throw new TemporaryAssistantNotFoundException();
        }

        $state = $this->lifetime->stateOf($profile, $exam->fecha->toDateString());

        if ($state !== TemporaryAssistantLifetime::STATE_ACTIVE) {
            throw new TemporaryAssistantEndedException();
        }

        return [$user, $profile];
    }

    /** Un solo ambiente: ese. Varios: el elegido, que debe ser de este examen. */
    private function resolveClassroom(Exam $exam, ?int $requested): int
    {
        $classroomIds = $exam->classrooms()->pluck('ambiente.id_ambiente')->map(fn ($id) => (int) $id)->all();

        if (count($classroomIds) === 1) {
            return $classroomIds[0];
        }

        if ($requested === null) {
            throw ValidationException::withMessages([
                'id_ambiente' => 'Debe elegir el ambiente del auxiliar temporal.',
            ]);
        }

        if (! in_array($requested, $classroomIds, true)) {
            throw ValidationException::withMessages([
                'id_ambiente' => 'El ambiente seleccionado no pertenece a este examen.',
            ]);
        }

        return $requested;
    }

    private function fingerprintOf(string $ci): string
    {
        $fingerprint = $this->fingerprint->ofText($ci);

        if ($fingerprint === null) {
            throw ValidationException::withMessages(['ci' => ValidCi::MESSAGE]);
        }

        return $fingerprint;
    }

    private function assertCiIsFree(int $examId, string $fingerprint): void
    {
        $taken = TemporaryAssistant::query()
            ->where('id_examen', $examId)
            ->whereNull('fecha_fin')
            ->where('ci_hmac', $fingerprint)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'ci' => 'Ya hay un auxiliar temporal vigente con este CI en el examen.',
            ]);
        }
    }

    /**
     * La cuenta con el primer código TMP libre. Una transacción anidada es un savepoint: una colisión con otra
     * petición simultánea no deja abortada la externa.
     *
     * @param  array{nombre: string, apellidos: string}  $data
     */
    private function createAccount(array $data, string $password): User
    {
        $config = (array) config('sciem.auxiliar_temporal');
        $candidates = $this->codes->candidates(
            SisCode::temporaryPrefix(),
            (int) $config['numero_minimo'],
            (int) $config['numero_maximo']
        );

        foreach ($candidates as $code) {
            if ($this->codes->exists($code)) {
                continue;
            }

            try {
                return DB::transaction(fn () => User::create([
                    'nombre' => $data['nombre'],
                    'apellido_paterno' => $data['apellidos'],
                    'apellido_materno' => null,
                    'correo' => strtolower($code) . '@' . $config['dominio_correo'],
                    'contrasenia' => Hash::make($password),
                    'cod_sis' => $code,
                    'estado' => User::ESTADO_ACTIVO,
                    'debe_cambiar_contrasenia' => false,
                ]));
            } catch (QueryException $e) {
                if (! $this->codes->isCollision($e)) {
                    throw $e;
                }
            }
        }

        throw new GuestCodesExhaustedException();
    }

    /**
     * Lo único que llega a la bitácora al crear: nada de contraseña, teléfono ni CI.
     *
     * @return array<string, mixed>
     */
    private function createdAuditValues(TemporaryAssistant $profile, User $user, int $classroomId): array
    {
        return [
            'id_usuario' => $user->id_usuario,
            'id_examen' => (int) $profile->id_examen,
            'id_ambiente' => $classroomId,
            'cod_sis' => $user->cod_sis,
            'estado' => $user->estado,
        ];
    }
}
