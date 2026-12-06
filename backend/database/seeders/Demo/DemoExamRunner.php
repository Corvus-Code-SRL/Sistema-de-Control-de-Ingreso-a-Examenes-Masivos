<?php

namespace Database\Seeders\Demo;

use App\Jobs\OpenEntryControlJob;
use App\Models\Exam;
use App\Models\User;
use App\Services\Academic\ExceptionalStudentData;
use App\Services\Academic\ExceptionalStudentService;
use App\Services\EntryControl\CloseOrdinaryEntryService;
use App\Services\EntryControl\EntryAttemptService;
use App\Services\EntryControl\EntryConfirmationService;
use App\Services\EntryControl\LateEntryService;
use App\Services\EntryControl\RoomAssignmentService;
use App\Services\EntryControl\VerificationService;
use App\Services\Exams\ExamLifecycleService;
use App\Services\Exams\ExamRosterService;
use App\Services\Exams\ExamScheduleExtensionService;
use App\Services\Exams\ExamTimerService;
use App\Services\Incidents\ExamSituationService;
use App\Services\Incidents\IncidentReportService;
use App\Services\Incidents\InProgressIncidentService;
use App\Support\ExamSituationType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recorre el día de un examen con el reloj simulado y los Services reales: apertura automática
 * (OpenEntryControlJob), ingresos y rechazos en la puerta, inicio automático, retrasos, situaciones,
 * incidencias, cronómetro, ampliación y cierre (manual o automático).
 */
final class DemoExamRunner
{
    private const DESCRIPTIONS = [
        1 => 'Se observó al estudiante consultando una hoja con fórmulas escondida bajo el examen.',
        2 => 'El documento presentado no coincide con la persona que rinde; se pidió el carnet otra vez.',
        3 => 'Tenía el celular encendido sobre el pupitre durante la resolución del examen.',
        4 => 'Conversaba en voz alta con otros estudiantes y no atendió dos llamadas de atención.',
    ];

    private DemoContext $context;
    private DemoImages $images;

    public function __construct(DemoContext $context)
    {
        $this->context = $context;
        $this->images = new DemoImages();
    }

    /**
     * @param array{present?: int, finish?: string, stop?: string, incidents?: int, retire?: bool,
     *     assistants?: array<int, User>, ineligible?: array<int, int>, alien?: bool, timer?: bool,
     *     close_ordinary?: bool, late?: int, late_requests?: bool, situations?: bool, exceptional?: bool,
     *     extend?: int, attempt_report?: bool} $options
     * @return array<int, int> ids de los reportes de incidencia creados
     */
    public function run(Exam $exam, User $teacher, array $options): array
    {
        $exam = $exam->fresh();
        $start = $this->clock($exam->fecha->format('Y-m-d') . ' ' . substr((string) $exam->hora_inicio, 0, 5));
        $opening = $start->copy()->subMinutes((int) $exam->minutos_apertura);
        $end = $start->copy()->addMinutes((int) $exam->duracion);
        $assistants = $options['assistants'] ?? [];

        $this->context->clock->run($opening->copy()->addMinute(), function () {
            app()->call([app(OpenEntryControlJob::class), 'handle']);
        });

        // «never»: nadie ingresa; el cierre automático lo corre DemoExamsSeeder cuando ya no queda otro examen
        // anterior a esa hora por recorrer (finishExpired cierra todos los vencidos, no solo este).
        if (($options['stop'] ?? null) === 'open' || ($options['finish'] ?? null) === 'never') {
            return [];
        }

        $eligible = $this->rosterIds($exam, true);
        $percent = $options['present'] ?? 86;
        $present = $this->enterStudents($exam, $teacher, $eligible, $percent, $opening, $start, $assistants);
        $attempts = $this->denyAtDoor($exam, $teacher, $options, $start);

        $this->context->clock->run($start, function () use ($start) {
            app(ExamLifecycleService::class)->startExpired($start);
        });

        if ($options['timer'] ?? false) {
            $this->context->clock->run($start->copy()->addMinutes(3), function () use ($exam, $teacher) {
                // El cronómetro arranca 3 minutos tarde y no puede pasar del fin del examen.
                $minutes = (int) $exam->duracion - 3;
                app(ExamTimerService::class)->save($exam->fresh(), $teacher->id_usuario, $minutes, false);
            });
        }

        $absent = array_values(array_diff($eligible, $present));
        $this->lateEntries($exam, $teacher, $absent, $options, $start, $assistants);

        if ($options['situations'] ?? false) {
            $this->situations($exam, $teacher, $present, $start);
        }

        if ($options['exceptional'] ?? false) {
            $this->exceptional($exam, $teacher, $start->copy()->addMinutes(18));
        }

        $reports = $this->incidents($exam, $teacher, $present, $options, $start, $assistants);

        if (($options['attempt_report'] ?? false) && $attempts !== []) {
            $reports[] = $this->reportAttempt($exam, $teacher, $attempts[0], $start->copy()->addMinutes(6));
        }

        if (($options['stop'] ?? null) === 'running') {
            return $reports;
        }

        $this->finish($exam, $teacher, $options['finish'] ?? 'manual', $end, $options['extend'] ?? 0);

        return $reports;
    }

    /** @return array<int, int> estudiantes de la lista del examen, habilitados o no */
    public function rosterIds(Exam $exam, bool $eligible): array
    {
        // Hasta que termina el examen, examen_estudiante guarda solo las excepciones: se lee la lista esperada.
        return app(ExamRosterService::class)->expected((int) $exam->id_examen)
            ->where('estado_habilitacion', $eligible ? '=' : '!=', 'HABILITADO')
            ->orderBy('id_estudiante')
            ->pluck('id_estudiante')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array<int, int> los que ingresaron */
    private function enterStudents(
        Exam $exam,
        User $teacher,
        array $eligible,
        int $percent,
        Carbon $opening,
        Carbon $start,
        array $assistants
    ): array {
        $service = app(EntryConfirmationService::class);
        $rooms = $exam->classrooms()->pluck('ambiente.id_ambiente')->map(fn ($id) => (int) $id)->all();
        $window = max(1, $opening->diffInSeconds($start) - 60);
        $present = [];
        $count = (int) round(count($eligible) * $percent / 100);
        $chosen = array_slice($eligible, 0, $count);

        foreach ($chosen as $index => $studentId) {
            $moment = $opening->copy()->addSeconds((int) ($window * ($index + 1) / (count($chosen) + 1)));
            $assigned = app(RoomAssignmentService::class)->assignedRoomFor((int) $exam->id_examen, $studentId);
            $roomId = $assigned === null ? $rooms[$index % count($rooms)] : (int) $assigned->id_ambiente;
            $actor = $assistants[$roomId] ?? $teacher;
            $input = ['id_estudiante' => $studentId, 'id_ambiente' => $roomId, 'confirmar_aviso_ambiente' => true];
            $ci = $this->context->students[$studentId]['ci'] ?? null;

            if ($ci !== null && $this->context->pool->chance(70)) {
                $input['ci'] = $ci;
            }

            $result = $this->context->clock->run($moment, fn () => $service->confirm($exam->fresh(), $input, $actor));

            if ($result['creado'] ?? false) {
                $present[] = $studentId;
            } else {
                $this->context->notes['ingreso:' . ($result['veredicto'] ?? '?')] =
                    'Ingresos no registrados con veredicto ' . ($result['veredicto'] ?? '?') . ': '
                    . ($result['motivo'] ?? '');
            }
        }

        return $present;
    }

    /**
     * Intentos rechazados en la puerta: no habilitados, un estudiante de otro examen y un rechazo manual por
     * identidad dudosa. Igual que el controlador: VerificationService y luego EntryAttemptService.
     *
     * @return array<int, int> ids de intentos rechazados a mano (para reportarlos)
     */
    private function denyAtDoor(Exam $exam, User $teacher, array $options, Carbon $start): array
    {
        $rooms = $exam->classrooms()->pluck('ambiente.id_ambiente')->map(fn ($id) => (int) $id)->all();
        $attempts = app(EntryAttemptService::class);
        $verification = app(VerificationService::class);
        $codes = [];

        foreach (array_slice($this->rosterIds($exam, false), 0, 2) as $studentId) {
            $codes[] = $this->context->students[$studentId]['cod_sis'] ?? null;
        }

        if ($options['alien'] ?? false) {
            $codes[] = $this->outsider($exam);
        }

        foreach (array_values(array_filter($codes)) as $index => $code) {
            $moment = $start->copy()->subMinutes(4 - $index);
            $input = ['cod_sis' => $code, 'id_ambiente' => $rooms[0]];
            $this->context->clock->run($moment, function () use ($exam, $teacher, $input, $attempts, $verification) {
                $verdict = $verification->verify((int) $exam->id_examen, $input, $teacher);
                $attempts->recordDenied((int) $exam->id_examen, $input, $teacher, $verdict);
            });
        }

        if (! ($options['attempt_report'] ?? false)) {
            return [];
        }

        $absent = array_values(array_diff($this->rosterIds($exam, true), $this->enteredIds($exam)));
        $code = $this->context->students[$absent[0] ?? 0]['cod_sis'] ?? null;

        if ($code === null) {
            return [];
        }

        $at = $start->copy()->subMinutes(1);
        $result = $this->context->clock->run($at, function () use ($exam, $teacher, $code, $rooms, $attempts) {
            return $attempts->reject($exam->fresh(), [
                'cod_sis' => $code,
                'id_ambiente' => $rooms[0],
                'motivo' => 'IDENTIDAD_DUDOSA',
                'observacion' => 'La foto del carnet no se parece a la persona que se presentó.',
            ], $teacher);
        });

        return isset($result['id_intento']) ? [(int) $result['id_intento']] : [];
    }

    private function lateEntries(
        Exam $exam,
        User $teacher,
        array $absent,
        array $options,
        Carbon $start,
        array $assistants
    ): void
    {
        $late = $options['late'] ?? 0;

        if ($late === 0 && ! ($options['close_ordinary'] ?? false)) {
            return;
        }

        $service = app(LateEntryService::class);
        $this->context->clock->run($start->copy()->addMinutes(15), function () use ($exam, $teacher) {
            app(CloseOrdinaryEntryService::class)->close($exam->fresh(), $teacher);
        });

        foreach (array_slice($absent, 0, $late) as $index => $studentId) {
            $roomId = $this->roomFor($exam, $studentId);
            $at = $start->copy()->addMinutes(20 + $index * 3);
            $this->context->clock->run($at, function () use ($service, $exam, $teacher, $studentId, $roomId) {
                $service->register($exam->fresh(), [
                    'id_estudiante' => $studentId,
                    'id_ambiente' => $roomId,
                    'confirmar_aviso_ambiente' => true,
                    'confirmar_otro_examen' => true,
                ], $teacher);
            });
        }

        if (! ($options['late_requests'] ?? false) || $assistants === []) {
            return;
        }

        // Solicitudes del auxiliar: una autorizada, una rechazada y una pendiente.
        $roomId = (int) array_key_first($assistants);
        $assistant = $assistants[$roomId];
        $pending = array_slice($absent, $late, 3);

        foreach ($pending as $index => $studentId) {
            $at = $start->copy()->addMinutes(28 + $index * 4);
            $request = $this->context->clock->run($at, function () use (
                $service,
                $exam,
                $assistant,
                $studentId,
                $roomId
            ) {
                return $service->request($exam->fresh(), [
                    'id_estudiante' => $studentId,
                    'id_ambiente' => $roomId,
                    'confirmar_aviso_ambiente' => true,
                    'confirmar_otro_examen' => true,
                ], $assistant);
            });

            if ($index === 2) {
                continue;
            }

            $at = $start->copy()->addMinutes(29 + $index * 4);
            $this->context->clock->run($at, function () use ($service, $exam, $teacher, $request, $index) {
                $index === 0
                    ? $service->authorize($exam->fresh(), (int) $request->id_solicitud, $teacher, true, true)
                    : $service->reject($exam->fresh(), (int) $request->id_solicitud, $teacher);
            });
        }
    }

    private function situations(Exam $exam, User $teacher, array $present, Carbon $start): void
    {
        $rooms = $exam->classrooms()->pluck('ambiente.id_ambiente')->map(fn ($id) => (int) $id)->all();
        $service = app(ExamSituationService::class);

        if (count($present) < 3) {
            return;
        }

        if (count($rooms) > 1) {
            $studentId = $present[1];
            $target = $rooms[0] === $this->roomFor($exam, $studentId) ? $rooms[1] : $rooms[0];
            $at = $start->copy()->addMinutes(9);
            $this->context->clock->run($at, function () use ($service, $exam, $teacher, $studentId, $target) {
                $service->register((int) $exam->id_examen, $studentId, [
                    'tipo' => ExamSituationType::ROOM_CHANGE,
                    'id_ambiente_destino' => $target,
                    'motivo' => 'El pupitre asignado estaba dañado; se lo reubicó en otro ambiente.',
                ], $teacher);
            });
        }

        $studentId = $present[2];
        $at = $start->copy()->addMinutes(12);
        $this->context->clock->run($at, function () use ($service, $exam, $teacher, $studentId) {
            $service->register((int) $exam->id_examen, $studentId, [
                'tipo' => ExamSituationType::IDENTIFICATION,
                'motivo' => 'Presentó un carnet vencido; se verificó con su credencial universitaria.',
            ], $teacher);
        });
    }

    /** @return array<int, int> */
    private function incidents(
        Exam $exam,
        User $teacher,
        array $present,
        array $options,
        Carbon $start,
        array $assistants
    ): array
    {
        $count = min($options['incidents'] ?? 0, max(0, count($present) - 4));
        $reports = [];
        $service = app(InProgressIncidentService::class);

        for ($i = 0; $i < $count; $i++) {
            $studentId = $present[count($present) - 1 - $i];
            $type = $this->context->pool->int(1, 4);
            $roomId = $this->roomFor($exam, $studentId);
            $actor = $assistants[$roomId] ?? $teacher;
            $file = $i % 3 === 2 ? null : ($type === 3 ? $this->images->phoneOnDesk() : $this->images->formulaSheet());
            $retire = ($options['retire'] ?? false) && $i === 0;

            $at = $start->copy()->addMinutes(35 + $i * 7);
            $report = $this->context->clock->run($at, function () use (
                $service,
                $exam,
                $studentId,
                $type,
                $roomId,
                $file,
                $actor,
                $retire
            ) {
                return $service->report((int) $exam->id_examen, $studentId, [
                    'id_tipo_falta' => $type,
                    'descripcion' => self::DESCRIPTIONS[$type],
                    'id_ambiente' => $roomId,
                    'retirar' => $retire,
                ], $file, $actor);
            });
            $reports[] = (int) $report->id_reporte_est;
        }

        return $reports;
    }

    /** Un estudiante del poblado que no figuraba en el examen (convalidación). */
    private function exceptional(Exam $exam, User $teacher, Carbon $moment): void
    {
        $code = $this->outsider($exam);
        $studentId = (int) DB::table('estudiante')->where('cod_sis', $code)->value('id_estudiante');
        $groupId = (int) DB::table('grupo_examen')->where('id_examen', $exam->id_examen)->value('id_grupo');

        if ($code === null || $groupId === 0) {
            $this->context->notes['excepcional'] = 'No se encontró un estudiante para el registro excepcional.';

            return;
        }

        $data = new ExceptionalStudentData(
            (int) $exam->id_examen,
            $teacher->id_usuario,
            $studentId,
            'Convalidación aprobada por la Dirección de Carrera; rinde con este grupo.',
            $groupId,
            (int) $this->context->groups[$groupId]['career'],
            (int) $exam->classrooms()->value('ambiente.id_ambiente')
        );

        $this->context->clock->run($moment, fn () => app(ExceptionalStudentService::class)->register($data));
    }

    private function reportAttempt(Exam $exam, User $teacher, int $attemptId, Carbon $moment): int
    {
        $report = $this->context->clock->run($moment, function () use ($exam, $teacher, $attemptId) {
            return app(IncidentReportService::class)->reportAttempt((int) $exam->id_examen, $attemptId, [
                'id_tipo_falta' => 2,
                'descripcion' => 'Intentó ingresar con un carnet que no era suyo; se retuvo el documento '
                    . 'para revisión.',
            ], null, $teacher);
        });

        return (int) $report->id_reporte_est;
    }

    private function finish(Exam $exam, User $teacher, string $mode, Carbon $end, int $extend): void
    {
        $lifecycle = app(ExamLifecycleService::class);

        if ($extend > 0) {
            $this->context->clock->run($end->copy()->addMinutes(2), function () use ($exam, $teacher, $extend) {
                app(ExamScheduleExtensionService::class)->extend($exam->fresh(), $teacher->id_usuario, $extend);
            });
            $end = $end->copy()->addMinutes($extend);
        }

        if ($mode === 'auto') {
            $this->context->clock->run($end->copy()->addMinutes(11), fn () => $lifecycle->finishExpired());

            return;
        }

        $this->context->clock->run($end->copy()->addMinutes(1), function () use ($lifecycle, $exam, $teacher) {
            $lifecycle->finishManually($exam->fresh(), $teacher->id_usuario);
        });
    }

    private function roomFor(Exam $exam, int $studentId): int
    {
        $room = DB::table('examen_estudiante')->where('id_examen', $exam->id_examen)
            ->where('id_estudiante', $studentId)->value('id_ambiente');

        return $room === null
            ? (int) $exam->classrooms()->value('ambiente.id_ambiente')
            : (int) $room;
    }

    /** @return array<int, int> */
    private function enteredIds(Exam $exam): array
    {
        return DB::table('examen_estudiante')->where('id_examen', $exam->id_examen)
            ->whereIn('estado_ingreso', ['INGRESO', 'CON_RETRASO'])->pluck('id_estudiante')
            ->map(fn ($id) => (int) $id)->all();
    }

    /** Código de un estudiante del poblado que no está en la lista de este examen. */
    public function outsider(Exam $exam): ?string
    {
        $inExam = array_flip(array_merge($this->rosterIds($exam, true), $this->rosterIds($exam, false)));

        foreach ($this->context->students as $id => $student) {
            if (! isset($inExam[$id])) {
                return $student['cod_sis'];
            }
        }

        return null;
    }

    private function clock(string $localDateTime): Carbon
    {
        return $this->context->clock->at($localDateTime);
    }
}
