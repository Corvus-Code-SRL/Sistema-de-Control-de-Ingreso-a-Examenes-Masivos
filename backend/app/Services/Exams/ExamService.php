<?php

namespace App\Services\Exams;

use App\Exceptions\Exams\ExamOwnershipException;
use App\Exceptions\Exams\ExamStateException;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Services\EntryControl\CloseOrdinaryEntryService;
use App\Models\ExamType;
use App\Models\Group;
use App\Models\TemporaryAssistant;
use App\Services\Academic\SubjectCatalogService;
use App\Services\Security\AuditLogService;
use App\Support\RecordStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Gestiona el registro y las operaciones sobre exámenes.
 *
 * El examen pertenece a un par materia-carrera y queda asociado al docente que lo
 * crea. Solo mientras está PROGRAMADO admite cambios o cancelación: desde que se
 * abre el control de ingreso su información general queda fija.
 */
class ExamService
{
    private const DEFAULT_CATEGORY = 'REGULAR';

    private SubjectCatalogService $subjectCatalog;

    private AuditLogService $auditLog;

    private ExamGroupService $groupService;

    private AssistantAvailabilityService $assistantAvailability;

    private ExamParticipantService $participants;

    private ExamCollaboratorService $collaborators;

    private TemporaryAssistantService $temporaryAssistants;

    private ExamScheduleConflictService $conflicts;

    public function __construct(
        SubjectCatalogService $subjectCatalog,
        AuditLogService $auditLog,
        ExamGroupService $groupService,
        AssistantAvailabilityService $assistantAvailability,
        ExamParticipantService $participants,
        ExamCollaboratorService $collaborators,
        TemporaryAssistantService $temporaryAssistants,
        ExamScheduleConflictService $conflicts
    ) {
        $this->subjectCatalog = $subjectCatalog;
        $this->auditLog = $auditLog;
        $this->groupService = $groupService;
        $this->assistantAvailability = $assistantAvailability;
        $this->participants = $participants;
        $this->collaborators = $collaborators;
        $this->temporaryAssistants = $temporaryAssistants;
        $this->conflicts = $conflicts;
    }

    /**
     * Catálogos del formulario: pares materia-carrera activos, ambientes activos y los
     * grupos del docente en el periodo activo.
     */
    public function formOptions(string $teacherId): array
    {
        $this->assertTeacherGiven($teacherId);

        $pairs = $this->subjectCatalog->listSubjectCareers($teacherId)['pairs']
            ->filter(function ($pair) {
                return $pair->estado === RecordStatus::ACTIVE
                    && $pair->subject->estado === RecordStatus::ACTIVE
                    && $pair->cantidad_grupos > 0;
            })
            ->values();

        $classrooms = Classroom::query()
            ->where('estado', RecordStatus::ACTIVE)
            ->orderBy('nro_aula')
            ->get();

        $groups = Group::query()
            ->withStudentCount()
            ->with('period')
            ->where('id_usuario_docente', $teacherId)
            ->where('id_gestion_periodo', $this->subjectCatalog->activePeriodId())
            ->where('estado', RecordStatus::ACTIVE)
            ->orderBy('id_carrera')
            ->orderBy('id_materia')
            ->orderBy('num_grupo')
            ->get();

        return [
            'pairs'      => $pairs,
            'classrooms' => $classrooms,
            'groups'     => $groups,
        ];
    }

    /**
     * Exámenes del docente indicado, del más próximo al más lejano (vista Programados).
     *
     * @param  bool  $withCollaborations  Suma los exámenes donde el docente es colaborador aceptado (HU-027).
     */
    public function listForTeacher(string $teacherId, bool $withCollaborations = false): Collection
    {
        $this->assertTeacherGiven($teacherId);

        $exams = Exam::query()
            ->with($this->listRelations())
            ->where(fn (Builder $query) => $this->whereOwnOrCollaborating($query, $teacherId, $withCollaborations))
            ->orderBy('fecha')
            ->orderBy('hora_inicio')
            ->get();

        $this->participants->applyFrozenStudentCounts($exams);

        return $exams;
    }

    /** Lo que muestra cada fila del listado: materia, ambientes y grupos con su cantidad de estudiantes. */
    private function listRelations(): array
    {
        return [
            'examType',
            'subject',
            'career',
            'classrooms',
            'groups' => fn ($query) => $query->withStudentCount(),
            'groups.period',
        ];
    }

    /**
     * Exámenes vigentes del docente (vista Programados): PROGRAMADO, del más próximo al más lejano.
     * Con el control de ingreso abierto siguen aquí hasta que llega su hora de inicio.
     *
     * El examen no guarda su período: lo da el período de sus grupos. Entra el que tiene al
     * menos un grupo del período activo y también el que aún no tiene grupos asignados, para que
     * un examen recién creado aparezca en la vista antes de vincularle sus grupos.
     *
     * @param  array<int, string>  $states  Estados que se incluyen; por omisión solo PROGRAMADO.
     * @param  bool  $withCollaborations  Suma los exámenes donde el docente es colaborador aceptado (HU-027). Solo
     *     la vista Programados lo pide: lo que se administra (invitar docentes) sigue siendo del creador.
     */
    public function listScheduledForTeacher(
        string $teacherId,
        array $states = [Exam::PROGRAMADO],
        bool $withCollaborations = false
    ): Collection {
        $this->assertTeacherGiven($teacherId);

        $activePeriodId = $this->subjectCatalog->activePeriodId();

        $exams = Exam::query()
            ->with($this->listRelations())
            ->where(fn (Builder $query) => $this->whereOwnOrCollaborating($query, $teacherId, $withCollaborations))
            ->whereIn('estado', $states)
            ->where(function (Builder $query) use ($activePeriodId) {
                $query->whereDoesntHave('groups')
                    ->orWhereHas('groups', function (Builder $groups) use ($activePeriodId) {
                        $groups->where('grupo.id_gestion_periodo', $activePeriodId);
                    });
            })
            ->orderBy('fecha')
            ->orderBy('hora_inicio')
            ->orderBy('id_examen')
            ->get();

        $this->participants->applyFrozenStudentCounts($exams);

        return $exams;
    }

    /** Detalle de un examen propio, para editarlo o gestionar sus grupos. */
    public function find(Exam $exam, string $teacherId): Exam
    {
        $this->assertTeacherGiven($teacherId);
        $this->assertOwnedBy($exam, $teacherId);

        return $this->loadDetail($exam);
    }

    /** Detalle de solo lectura: el del creador y el de un colaborador que aceptó la invitación (HU-027). */
    public function findReadable(Exam $exam, string $teacherId): Exam
    {
        $this->assertTeacherGiven($teacherId);

        if (! $this->collaborators->isTeacherOf($exam, $teacherId)) {
            throw new ExamOwnershipException();
        }

        return $this->loadDetail($exam);
    }

    private function whereOwnOrCollaborating(Builder $query, string $teacherId, bool $withCollaborations): void
    {
        if ($withCollaborations) {
            $this->collaborators->whereTaughtBy($query, $teacherId);

            return;
        }

        $query->where('id_usuario_docente', $teacherId);
    }

    public function create(array $data, string $teacherId): Exam
    {
        $this->assertTeacherGiven($teacherId);

        $exam = DB::transaction(function () use ($data, $teacherId) {
            $attributes = $this->prepareAttributes($data, $teacherId);

            $this->conflicts->lockSchedules($teacherId, $data['ambientes']);
            $this->conflicts->assertNoUnconfirmedWarnings($data, $teacherId, null);

            $exam = Exam::create($attributes + [
                'id_usuario_docente' => $teacherId,
                'estado'             => Exam::PROGRAMADO,
            ]);

            $exam->classrooms()->attach($data['ambientes']);

            $this->groupService->assignGroups(
                $exam,
                $data['grupos'],
                $teacherId
            );

            $after = $exam->getAttributes();
            $after['ambientes'] = $data['ambientes'];
            $after['grupos'] = $data['grupos'];

            $this->auditLog->registrar(
                'CREAR',
                'examen',
                null,
                $after,
                $teacherId
            );

            return $exam;
        });

        return $this->loadDetail($exam);
    }

    /**
     * Criterios 10 y 11: la información general solo cambia mientras el examen está
     * PROGRAMADO y sin abrir el control de ingreso: después, nombre, fecha, hora, duración y materia quedan fijos.
     */
    public function update(Exam $exam, array $data, string $teacherId): Exam
    {
        $this->assertTeacherGiven($teacherId);

        $exam = DB::transaction(function () use ($exam, $data, $teacherId) {
            // Mantener el orden de bloqueo: auxiliar -> examen.
            $lockedAssistantIds = $this->lockCurrentAssistantUsers(
                (int) $exam->id_examen
            );

            $exam = $this->lockExam($exam);

            $this->assertOwnedBy($exam, $teacherId);

            if ($exam->estado !== Exam::PROGRAMADO || CloseOrdinaryEntryService::hasOpened((int) $exam->id_examen)) {
                throw new ExamStateException($this->notEditableMessage($exam->estado));
            }

            // Detectar auxiliares habilitados mientras se esperaban los bloqueos.
            $currentAssistantIds = DB::table('examen_auxiliar')
                ->where('id_examen', $exam->id_examen)
                ->pluck('id_usuario')
                ->all();

            if (array_diff($currentAssistantIds, $lockedAssistantIds) !== []) {
                throw ValidationException::withMessages([
                    'auxiliares' => [
                        'La lista de auxiliares cambió durante la edición. Vuelva a intentarlo.',
                    ],
                ]);
            }

            $before = $exam->getAttributes();
            $before['ambientes'] = $exam->classrooms()
                ->pluck('ambiente.id_ambiente')
                ->map(fn ($id) => (int) $id)
                ->all();

            $attributes = $this->prepareAttributes($data, $teacherId);

            $this->conflicts->lockSchedules($teacherId, $data['ambientes']);
            $this->conflicts->assertNoUnconfirmedWarnings(
                $data,
                $teacherId,
                $exam->id_examen
            );

            $exam->update($attributes);
            $this->releaseRemovedClassrooms($exam, $data['ambientes']);
            $exam->classrooms()->sync($data['ambientes']);

            // Revalidar utilizando el horario y los ambientes actualizados.
            $assistants = DB::table('examen_auxiliar')
                ->where('id_examen', $exam->id_examen)
                ->orderBy('id_usuario')
                ->get(['id_usuario', 'id_ambiente']);

            foreach ($assistants as $assistant) {
                $this->assistantAvailability->assertAvailable(
                    $exam,
                    (string) $assistant->id_usuario,
                    $assistant->id_ambiente === null
                        ? null
                        : (int) $assistant->id_ambiente
                );
            }

            $after = $exam->getAttributes();
            $after['ambientes'] = $exam->classrooms()
                ->pluck('ambiente.id_ambiente')
                ->map(fn ($id) => (int) $id)
                ->all();

            $this->auditLog->registrar(
                'MODIFICAR',
                'examen',
                $before,
                $after,
                $teacherId
            );

            return $exam;
        });

        return $this->loadDetail($exam);
    }

    /**
     * Bloquea los auxiliares habilitados antes de bloquear el examen.
     *
     * Mantiene el orden utilizado al habilitar y asignar auxiliares.
     */
    private function lockCurrentAssistantUsers(int $examId): array
    {
        $assistantIds = DB::table('examen_auxiliar')
            ->where('id_examen', $examId)
            ->orderBy('id_usuario')
            ->pluck('id_usuario')
            ->all();

        foreach ($assistantIds as $assistantId) {
            DB::table('usuario')
                ->where('id_usuario', $assistantId)
                ->lockForUpdate()
                ->first();
        }

        return $assistantIds;
    }

    /**
     * Un auxiliar no puede quedar en un ambiente que el examen ya no tiene (FK
     * examen_auxiliar → examen_ambiente). Antes del sync quedan sin ambiente solo
     * los auxiliares de los ambientes quitados; el docente les asigna otro desde
     * la sección Personal del examen (HU-09).
     */
    private function releaseRemovedClassrooms(Exam $exam, array $classroomIds): void
    {
        $removedTemporary = $exam->assistants()
            ->where('tipo', ExamAssistant::TYPE_TEMPORARY)
            ->whereNotNull('id_ambiente')
            ->whereNotIn('id_ambiente', $classroomIds)
            ->pluck('id_usuario');

        // HU-067: un auxiliar temporal vigente no se queda sin ambiente; el docente lo desactiva antes de quitarlo.
        $stillActive = TemporaryAssistant::query()
            ->whereIn('id_usuario', $removedTemporary)
            ->whereNull('fecha_fin')
            ->exists();

        if ($stillActive) {
            throw ValidationException::withMessages([
                'ambientes' => [
                    'Hay auxiliares temporales vigentes en un ambiente que quiere quitar. '
                    . 'Desactívelos antes de quitar el ambiente.',
                ],
            ]);
        }

        $exam->assistants()
            ->whereNotNull('id_ambiente')
            ->whereNotIn('id_ambiente', $classroomIds)
            ->update(['id_ambiente' => null]);
    }

    /**
     * Criterio 12: se cancela solo mientras el control de ingreso no empezó. El examen
     * no se borra: pasa a CANCELADO y la bitácora guarda quién lo canceló y cuándo.
     */
    public function cancel(Exam $exam, string $teacherId): Exam
    {
        $this->assertTeacherGiven($teacherId);

        $exam = DB::transaction(function () use ($exam, $teacherId) {
            $exam = $this->lockExam($exam);

            $this->assertOwnedBy($exam, $teacherId);

            if ($exam->estado !== Exam::PROGRAMADO || CloseOrdinaryEntryService::hasOpened((int) $exam->id_examen)) {
                throw new ExamStateException($this->notCancellableMessage($exam->estado));
            }

            $exam->update(['estado' => Exam::CANCELADO]);
            app(ExamInvitationExpiryService::class)->voidPendingForExam((int) $exam->id_examen);
            $this->temporaryAssistants->closeForExam($exam, $teacherId);

            $this->auditLog->registrar(
                'CANCELAR',
                'examen',
                ['id_examen' => $exam->id_examen, 'estado' => Exam::PROGRAMADO],
                ['id_examen' => $exam->id_examen, 'estado' => Exam::CANCELADO],
                $teacherId
            );

            return $exam;
        });

        return $this->loadDetail($exam);
    }

    private function assertTeacherGiven(string $teacherId): void
    {
        if ($teacherId === '') {
            throw new RuntimeException('No hay un docente autenticado que ejecute la operación.');
        }
    }

    /**
     * Columnas del examen a partir de los datos validados. El par debe estar activo
     * (materia y materia_carrera, regla de HU-16) y el tipo sale del catálogo.
     */
    private function prepareAttributes(array $data, string $teacherId): array
    {
        $this->subjectCatalog->findSelectablePair(
            (int) $data['id_carrera'],
            (int) $data['id_materia'],
            $teacherId
        );

        $startsAt = $this->conflicts->startsAt($data);

        $attributes = [
            'nombre_examen'  => $data['nombre_examen'],
            'fecha'          => $data['fecha'],
            'hora_inicio'    => $data['hora_inicio'],
            // Puede quedar menor que hora_inicio si el examen cruza la medianoche.
            'hora_fin'       => $startsAt->copy()->addMinutes((int) $data['duracion'])->format('H:i'),
            'duracion'       => (int) $data['duracion'],
            'normas'         => $data['normas'] ?? null,
            'id_tipo_examen' => $this->resolveExamTypeId($data['categoria'] ?? self::DEFAULT_CATEGORY),
            'id_carrera'     => (int) $data['id_carrera'],
            'id_materia'     => (int) $data['id_materia'],
        ];

        if (array_key_exists('minutos_apertura', $data)) {
            $attributes['minutos_apertura'] = (int) $data['minutos_apertura'];
        }

        return $attributes;
    }

    /**
     * El tipo se toma del catálogo tipo_examen; crear un examen nunca crea tipos.
     */
    private function resolveExamTypeId(string $category): int
    {
        $typeId = ExamType::query()
            ->where('categoria', $category)
            ->orderBy('id_tipo_examen')
            ->value('id_tipo_examen');

        if ($typeId === null) {
            throw ValidationException::withMessages([
                'categoria' => ["No hay un tipo de examen registrado para la categoría {$category}."],
            ]);
        }

        return (int) $typeId;
    }

    private function lockExam(Exam $exam): Exam
    {
        return Exam::query()->whereKey($exam->id_examen)->lockForUpdate()->firstOrFail();
    }

    private function assertOwnedBy(Exam $exam, string $teacherId): void
    {
        if ((string) $exam->id_usuario_docente !== $teacherId) {
            throw new ExamOwnershipException();
        }
    }

    private function loadDetail(Exam $exam): Exam
    {
        $exam = $exam->fresh($this->listRelations());

        $this->participants->applyFrozenStudentCounts([$exam]);

        return $exam;
    }

    private function notEditableMessage(string $status): string
    {
        return $status === Exam::CANCELADO
            ? 'El examen está cancelado y ya no puede modificarse.'
            : 'El control de ingreso del examen ya se inició: su información general no puede modificarse.';
    }

    private function notCancellableMessage(string $status): string
    {
        return $status === Exam::CANCELADO
            ? 'El examen ya está cancelado.'
            : 'El control de ingreso del examen ya se inició: el examen no puede cancelarse.';
    }
}
