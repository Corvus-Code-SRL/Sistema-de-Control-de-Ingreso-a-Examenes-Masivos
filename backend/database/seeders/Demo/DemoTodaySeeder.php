<?php

namespace Database\Seeders\Demo;

use App\Models\Exam;
use App\Models\User;
use App\Services\Exams\TemporaryAssistantService;
use App\Support\Cache\EntryControlCacheCleaner;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Exámenes de hoy, relativos a la hora real del poblado, para capturar el control de ingreso y el examen en curso:
 *
 * - A (bd1, Segundo Parcial): en curso, inició hace 75 min, dura 4 h. Auxiliar con ambiente, auxiliar sin
 *   ambiente, dos Auxiliares temporales (uno desactivado), cronómetro, situaciones, incidencias pendientes,
 *   retiro, intentos rechazados y de otro examen.
 * - B (intro1, Práctica Evaluada): en curso, inició hace 65 min. Ingreso ordinario cerrado, retrasos,
 *   solicitudes del auxiliar y un estudiante excepcional.
 * - C (calc1, Recuperatorio): en curso, termina 60 min después del poblado (ventana para «Ampliar» y
 *   «Terminar»). La invitación al colaborador quedó pendiente y pasa a «Sin efecto» al abrirse el control.
 * - D (calc1, Examen de Mesa, MESA): empieza en 2 h con apertura de 120 min: el control queda abierto.
 *
 * --desde-ahora (fromNow) acorta los horarios para capturar de noche: A y B empezaron hace 55 y 45 min (sus
 * eventos simulados quedan en el pasado), C termina 40 min después del poblado y D abre su control ya y empieza en
 * 60 min. Todos terminan antes de las 23:55.
 *
 * rebuild() (--solo-hoy) borra antes los exámenes de hoy y sus filas: escritura directa, solo sobre datos demo.
 */
final class DemoTodaySeeder
{
    /** Hijas de examen en orden de borrado (las que dependen de otras van primero). */
    private const CHILD_TABLES = [
        'reporte_estudiante', 'situacion_examen', 'solicitud_ingreso_retraso', 'intento_ingreso',
        'examen_estudiante', 'distribucion_ambiente', 'auxiliar_temporal', 'examen_auxiliar', 'invitacion_examen',
        'grupo_examen', 'examen_ambiente',
    ];

    private DemoContext $context;
    private DemoExamFactory $factory;
    private DemoExamRunner $runner;

    /** @var array<string, int> */
    private array $groups;

    /** @var array<string, string> ventana de cada examen para el resumen */
    public array $windows = [];

    private bool $fromNow;

    /** @param array<string, int> $groups grupos fijos */
    public function __construct(DemoContext $context, DemoExamFactory $factory, array $groups, bool $fromNow = false)
    {
        $this->fromNow = $fromNow;
        $this->context = $context;
        $this->factory = $factory;
        $this->runner = new DemoExamRunner($context);
        $this->groups = $groups;
    }

    public function run(): void
    {
        // La hora real de este paso, no la del inicio del poblado: la ventana del examen C cuenta desde aquí.
        $now = Carbon::now($this->context->clock->timezone());
        self::assertWithinHours($now, $this->fromNow);

        $this->examA($now);
        $this->examB($now);
        $this->examC($now);
        $this->examD($now);
    }

    /** Antes de las 08:00 los exámenes en curso empezarían de madrugada; después de las 19:00, D cruza el día. */
    public static function assertWithinHours(Carbon $now, bool $fromNow = false): void
    {
        if ($fromNow) {
            // El último en terminar es D: 90 min después del poblado, y debe acabar el mismo día.
            if ($now->hour < 8 || $now->copy()->addMinutes(95)->greaterThan($now->copy()->setTime(23, 55))) {
                throw new RuntimeException('--desde-ahora corre entre las 08:00 y las 22:20 (hora de La Paz).');
            }

            return;
        }

        if ($now->hour < 8 || $now->hour >= 19) {
            throw new RuntimeException('Los exámenes de hoy se arman entre las 08:00 y las 19:00 (hora de La Paz).');
        }
    }

    /** Borra los exámenes de hoy y todo lo que cuelga de ellos, y vuelve a crearlos. */
    public function rebuild(): void
    {
        self::assertWithinHours(Carbon::now($this->context->clock->timezone()), $this->fromNow);
        $today = $this->context->today()->format('Y-m-d');
        $examIds = Exam::query()->whereDate('fecha', $today)->pluck('id_examen')->map(fn ($id) => (int) $id)->all();

        if ($examIds !== [] && DB::table('central_riesgo as c')
            ->join('reporte_estudiante as r', 'r.id_reporte_est', '=', 'c.id_reporte_est')
            ->whereIn('r.id_examen', $examIds)->exists()) {
            throw new RuntimeException(
                'Hay registros de la Central de riesgo de hoy: no se borran exámenes con ellos.'
            );
        }

        $admin = $this->context->account('admin');

        foreach (Exam::query()->whereIn('id_examen', $examIds)->get() as $exam) {
            app(TemporaryAssistantService::class)->closeForExam($exam, $admin->id_usuario);
        }

        DB::transaction(function () use ($examIds) {
            foreach (self::CHILD_TABLES as $table) {
                DB::table($table)->whereIn('id_examen', $examIds)->delete();
            }

            DB::table('examen')->whereIn('id_examen', $examIds)->delete();
        });

        app(EntryControlCacheCleaner::class)->clear();
        $this->run();
    }

    private function examA(Carbon $now): void
    {
        $teacher = $this->context->account('teacher');
        $start = $this->minute($now->copy()->subMinutes($this->fromNow ? 55 : 75));
        $exam = $this->prepare($teacher, 'bd1', $start, 'Segundo Parcial', $this->fromNow ? 150 : 240, ['rooms' => 2]);
        $rooms = $this->roomsOf($exam);
        $daniela = $this->context->account('assistant');
        $eve = $start->copy()->subDay();
        $this->factory->enableAssistant($exam, $teacher, $daniela, $rooms[0], $eve->copy()->setTime(20, 30));
        $joel = $this->context->account('assistant2');
        $this->factory->enableAssistant($exam, $teacher, $joel, null, $eve->copy()->setTime(20, 34));
        $this->temporaryAssistants($exam, $teacher, $rooms[count($rooms) - 1], $start);

        $this->runner->run($exam, $teacher, [
            'present' => 84, 'timer' => true, 'incidents' => 3, 'retire' => true, 'situations' => true,
            'alien' => true, 'attempt_report' => true, 'assistants' => [$rooms[0] => $daniela], 'stop' => 'running',
        ]);
        $this->windows['A'] = $this->window($exam);
    }

    private function examB(Carbon $now): void
    {
        $teacher = $this->context->account('teacher');
        $start = $this->minute($now->copy()->subMinutes($this->fromNow ? 45 : 65));
        $exam = $this->prepare($teacher, 'intro1', $start, 'Práctica Evaluada', $this->fromNow ? 140 : 240, [
            'rooms' => 1,
        ]);
        $room = $this->roomsOf($exam)[0];
        $assistant = $this->context->assistants[0] ?? $this->context->account('assistant2');
        $this->factory->enableAssistant($exam, $teacher, $assistant, $room, $start->copy()->subDay()->setTime(19, 50));

        $this->runner->run($exam, $teacher, [
            'present' => 80, 'close_ordinary' => true, 'late' => 2, 'late_requests' => true, 'exceptional' => true,
            'incidents' => 1, 'assistants' => [$room => $assistant], 'stop' => 'running',
        ]);
        $this->windows['B'] = $this->window($exam);
    }

    private function examC(Carbon $now): void
    {
        $teacher = $this->context->account('teacher');
        $start = $this->minute($now->copy()->subMinutes($this->fromNow ? 10 : 30));
        $exam = $this->prepare($teacher, 'calc1', $start, 'Recuperatorio', $this->fromNow ? 50 : 90, ['rooms' => 1]);
        (new DemoExamsSeeder($this->context, $this->factory, $this->groups))
            ->invite($exam, $teacher, $this->context->account('collaborator'), 'pending', false);

        $this->runner->run($exam, $teacher, ['present' => 90, 'timer' => true, 'stop' => 'running']);
        $this->windows['C'] = $this->window($exam);
    }

    private function examD(Carbon $now): void
    {
        $teacher = $this->context->account('teacher');
        $start = $this->minute($now->copy()->addMinutes($this->fromNow ? 60 : 120));
        $exam = $this->prepare($teacher, 'calc1', $start, 'Examen de Mesa', $this->fromNow ? 30 : 120, [
            'rooms' => 1, 'opening' => $this->fromNow ? 90 : 120, 'category' => 'MESA',
        ]);

        $this->runner->run($exam, $teacher, ['stop' => 'open']);
        $this->windows['D'] = $this->window($exam);
    }

    private function prepare(User $teacher, string $key, Carbon $start, string $name, int $duration, array $extra): Exam
    {
        $groupId = $this->groups[$key];
        $exam = $this->factory->create($extra + [
            'teacher' => $teacher, 'groups' => [$groupId], 'start' => $start, 'name' => $name,
            'duration' => $duration, 'created' => $this->context->day('-6 days', '18:40'),
        ]);
        $excluded = array_slice($this->context->groups[$groupId]['students'], -2);
        $this->factory->uploadEligible($exam, $teacher, $excluded, $this->context->day('-2 days', '20:05'));
        $this->factory->distribute($exam, $teacher, $this->context->day('-1 day', '21:10'));

        return $exam->fresh();
    }

    /** Dos Auxiliares temporales en el último ambiente; el segundo queda desactivado. */
    private function temporaryAssistants(Exam $exam, User $teacher, int $roomId, Carbon $start): void
    {
        $service = app(TemporaryAssistantService::class);

        foreach ([0, 1] as $index) {
            $person = $this->context->pool->person();
            $moment = $start->copy()->subMinutes(40 - $index * 5);
            $created = $this->context->clock->run($moment, fn () => $service->create($exam->fresh(), [
                'nombre' => $person['nombre'],
                'apellidos' => $person['apellido_paterno'] . ' ' . $person['apellido_materno'],
                'ci' => $this->context->pool->ci(),
                'telefono' => $this->context->pool->phone(),
                'id_ambiente' => $roomId,
            ], $teacher->id_usuario));

            if ($index === 0) {
                $this->context->credentials['Auxiliar temporal (examen A)'] =
                    [$created['usuario']->cod_sis, $created['contrasenia']];

                continue;
            }

            $this->context->clock->run($moment->copy()->addMinutes(20), fn () => $service->deactivate(
                $exam->fresh(),
                $created['usuario']->id_usuario,
                $teacher->id_usuario
            ));
        }
    }

    /** @return array<int, int> */
    private function roomsOf(Exam $exam): array
    {
        return $exam->classrooms()->orderBy('ambiente.id_ambiente')->pluck('ambiente.id_ambiente')
            ->map(fn ($id) => (int) $id)->all();
    }

    private function minute(Carbon $moment): Carbon
    {
        return $moment->copy()->setSecond(0)->setMicrosecond(0);
    }

    private function window(Exam $exam): string
    {
        $exam = $exam->fresh();
        $start = $this->context->clock->at(
            $exam->fecha->format('Y-m-d') . ' ' . substr((string) $exam->hora_inicio, 0, 5)
        );

        return sprintf(
            '%s %s, de %s a %s (%s)',
            $exam->nombre_examen,
            $exam->fecha->format('d/m/Y'),
            $start->format('H:i'),
            $start->copy()->addMinutes((int) $exam->duracion)->format('H:i'),
            $exam->estado
        );
    }
}
