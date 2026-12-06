<?php

namespace Database\Seeders\Demo;

use App\Models\Exam;
use App\Models\User;
use App\Services\Academic\AssistantService;
use App\Services\Exams\AssistantClassroomService;
use App\Services\Exams\Distribution\RoomDistributionQueryService;
use App\Services\Exams\Distribution\RoomDistributionSaveService;
use App\Services\Exams\ExamEligibleListService;
use App\Services\Exams\ExamService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Prepara exámenes con los Services reales: registro (ExamService), lista de habilitados
 * (ExamEligibleListService), distribución por apellido (RoomDistribution*) y auxiliares del examen
 * (AssistantService, AssistantClassroomService). Reserva los ambientes para que dos exámenes no choquen.
 */
final class DemoExamFactory
{
    public const NAMES = [
        'Primer Parcial', 'Segundo Parcial', 'Examen Final', 'Segunda Instancia', 'Práctica Evaluada',
    ];

    private const RULES = 'Ingresar con carnet de identidad. Celulares apagados y guardados. Solo calculadora '
        . 'científica. No se permite salir del ambiente durante la primera hora.';

    private DemoContext $context;

    /** @var array<int, array<int, array{0: int, 1: int}>> intervalos ocupados (timestamps) por ambiente */
    private array $bookings = [];

    public function __construct(DemoContext $context)
    {
        $this->context = $context;
    }

    /**
     * @param array{teacher: User, groups: array<int, int>, start: Carbon, duration?: int, opening?: int,
     *     name?: string, category?: string, created?: Carbon, rooms?: int, short?: bool} $spec
     */
    public function create(array $spec): Exam
    {
        $group = $this->context->groups[$spec['groups'][0]];
        $duration = $spec['duration'] ?? 90;
        $opening = $spec['opening'] ?? 10;
        $students = $this->studentCount($spec['groups']);
        $rooms = $this->pickRooms($group['faculty'], $spec['start'], $duration + 130, $students, $spec);
        $created = $spec['created']
            ?? $spec['start']->copy()->subDays($this->context->pool->int(6, 14))->setTime(18, 20);

        return $this->context->clock->run($created, function () use ($spec, $group, $duration, $opening, $rooms) {
            return app(ExamService::class)->create([
                'nombre_examen' => $spec['name'] ?? $this->context->pool->pick(self::NAMES),
                'id_carrera' => $group['career'],
                'id_materia' => $group['subject'],
                'categoria' => $spec['category'] ?? 'REGULAR',
                'fecha' => $spec['start']->format('Y-m-d'),
                'hora_inicio' => $spec['start']->format('H:i'),
                'duracion' => $duration,
                'minutos_apertura' => $opening,
                'ambientes' => $rooms,
                'grupos' => $spec['groups'],
                'normas' => self::RULES,
                'confirmar_advertencias' => true,
            ], $spec['teacher']->id_usuario);
        });
    }

    /** Carga la lista de habilitados: todos menos los excluidos quedan «Habilitado». */
    public function uploadEligible(Exam $exam, User $teacher, array $excludedIds, Carbon $moment): void
    {
        // examen_estudiante sigue vacía hasta la primera carga: se parte de la nómina de los grupos del examen.
        $codes = DB::table('grupo_examen as gx')
            ->join('grupo_estudiante as gs', 'gs.id_grupo', '=', 'gx.id_grupo')
            ->join('estudiante as e', 'e.id_estudiante', '=', 'gs.id_estudiante')
            ->where('gx.id_examen', $exam->id_examen)
            ->whereNotIn('gs.id_estudiante', $excludedIds)
            ->distinct()
            ->get(['e.cod_sis', 'e.apellido_paterno', 'e.nombre']);
        $path = storage_path('app/demo/habilitados-' . $exam->id_examen . '.csv');
        File::ensureDirectoryExists(dirname($path));
        $lines = ['Estudiante,Apellidos,Nombres,Carrera'];

        foreach ($codes as $row) {
            $lines[] = "{$row->cod_sis},{$row->apellido_paterno},{$row->nombre},";
        }

        File::put($path, implode("\n", $lines) . "\n");

        $this->context->clock->run($moment, function () use ($exam, $teacher, $path) {
            $service = app(ExamEligibleListService::class);
            $preview = $service->preview((int) $exam->id_examen, $path, 'csv', $teacher->id_usuario);
            $service->replaceFromUpload((int) $exam->id_examen, $preview->token(), $teacher->id_usuario);
        });
        File::delete($path);
    }

    /** Distribución por apellido, guardada. Solo con dos ambientes o más. */
    public function distribute(Exam $exam, User $teacher, Carbon $moment): void
    {
        if ($exam->classrooms()->count() < 2) {
            return;
        }

        $this->context->clock->run($moment, function () use ($exam, $teacher) {
            $query = app(RoomDistributionQueryService::class);
            $proposal = $query->proposal((int) $exam->id_examen, $teacher->id_usuario);
            $current = $query->current((int) $exam->id_examen, $teacher->id_usuario);
            $assignments = array_values(array_filter(array_map(fn (array $student) => [
                'id_estudiante' => (int) $student['id_estudiante'],
                'id_ambiente' => $student['id_ambiente'] === null ? null : (int) $student['id_ambiente'],
            ], $proposal['estudiantes']), fn (array $row) => $row['id_ambiente'] !== null));

            app(RoomDistributionSaveService::class)->save(
                (int) $exam->id_examen,
                $current['version'],
                $assignments,
                $teacher->id_usuario
            );
        });
    }

    public function enableAssistant(Exam $exam, User $teacher, User $assistant, ?int $roomId, Carbon $moment): void
    {
        $this->context->clock->run($moment, function () use ($exam, $teacher, $assistant, $roomId) {
            app(AssistantService::class)
                ->enableForExam((int) $exam->id_examen, $assistant->id_usuario, $teacher->id_usuario);

            if ($roomId !== null) {
                app(AssistantClassroomService::class)
                    ->assign($exam, $assistant->id_usuario, $roomId, $teacher->id_usuario);
            }
        });
    }

    /** @param array<int, int> $groupIds */
    private function studentCount(array $groupIds): int
    {
        $ids = [];

        foreach ($groupIds as $groupId) {
            foreach ($this->context->groups[$groupId]['students'] as $id) {
                $ids[$id] = true;
            }
        }

        return count($ids);
    }

    /**
     * Ambientes libres en ese horario, de la facultad del grupo primero, hasta cubrir a los estudiantes
     * (o quedarse cortos a propósito con short). Reserva el horario más el margen de cierre.
     *
     * @return array<int, int>
     */
    private function pickRooms(string $faculty, Carbon $start, int $minutes, int $students, array $spec): array
    {
        $wanted = $spec['rooms'] ?? ($students > 45 ? 2 : 1);
        $from = $start->copy()->subMinutes(($spec['opening'] ?? 10) + 5)->getTimestamp();
        $to = $start->copy()->addMinutes($minutes)->getTimestamp();
        $candidates = $this->context->rooms[$faculty] ?? [];

        foreach ($this->context->rooms as $other => $ids) {
            if ($other !== $faculty) {
                $candidates = array_merge($candidates, $ids);
            }
        }

        $chosen = [];
        $capacity = 0;

        foreach ($candidates as $roomId) {
            if (! $this->isFree($roomId, $from, $to)) {
                continue;
            }

            $chosen[] = $roomId;
            $capacity += $this->context->capacity[$roomId];

            if (count($chosen) >= $wanted && ($capacity >= $students || ! empty($spec['short']))) {
                break;
            }
        }

        if (! empty($spec['short'])) {
            usort($chosen, fn (int $a, int $b) => $this->context->capacity[$a] <=> $this->context->capacity[$b]);
            $chosen = array_slice($chosen, 0, $wanted);
        }

        if ($chosen === []) {
            throw new \RuntimeException('No quedan ambientes libres el ' . $start->format('d/m/Y H:i')
                . ': el período vigente empezó hace muy poco para repartir los exámenes pasados.');
        }

        foreach ($chosen as $roomId) {
            $this->bookings[$roomId][] = [$from, $to];
        }

        return $chosen;
    }

    private function isFree(int $roomId, int $from, int $to): bool
    {
        foreach ($this->bookings[$roomId] ?? [] as [$start, $end]) {
            if ($from < $end && $start < $to) {
                return false;
            }
        }

        return true;
    }
}
