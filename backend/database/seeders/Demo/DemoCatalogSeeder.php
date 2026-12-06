<?php

namespace Database\Seeders\Demo;

use App\Models\Career;
use App\Models\Subject;
use App\Services\Academic\SubjectCareerAssignmentService;
use App\Services\Academic\SubjectCareerUnassignmentService;
use App\Services\Exams\ClassroomService;
use Illuminate\Support\Facades\DB;

/**
 * Ambientes (ClassroomService), oferta de materias del período vigente (SubjectCareerAssignmentService) y una
 * materia desvinculada (SubjectCareerUnassignmentService). Usa el catálogo real de la UMSS que ya cargó
 * AcademicCatalogSeeder: no crea facultades, carreras ni materias.
 */
final class DemoCatalogSeeder
{
    /** Carreras del poblado por código de facultad (códigos reales del catálogo). */
    public const CAREERS = [
        'FCYT' => ['411702', '134111', '309801', '320902'],
        'FCE' => ['059801', '089801'],
        'FHCE' => ['240101', '251302'],
    ];

    /** Ambientes al estilo UMSS: número y letra, agrupados por facultad. */
    private const ROOMS = [
        'FCYT' => [
            'place' => 'Fac. de Ciencias y Tecnología, bloque %s, %s · Campus Central, Las Cuadras',
            'codes' => ['690A', '690B', '690C', '690D', '691A', '691B', '691C', '692A'],
        ],
        'FCE' => [
            'place' => 'Fac. de Ciencias Económicas, edificio %s, %s · Campus Central, Las Cuadras',
            'codes' => ['623', '624', '625', '626'],
        ],
        'FHCE' => [
            'place' => 'Fac. de Humanidades y Cs. de la Educación, bloque %s, %s · Campus Central, Las Cuadras',
            'codes' => ['540A', '540B', '540C'],
        ],
    ];

    private const FLOORS = ['planta baja', 'primer piso', 'segundo piso', 'tercer piso'];

    /** Materia ofertada y sin grupos que queda «Desvinculada» para la pantalla de Reactivar. */
    private const UNASSIGNED = ['411702', '1803002'];

    private DemoContext $context;

    public function __construct(DemoContext $context)
    {
        $this->context = $context;
    }

    public function run(): void
    {
        $this->seedRooms();
        $this->seedOfferings();
        $this->unassignOne();
    }

    private function seedRooms(): void
    {
        $service = app(ClassroomService::class);
        $admin = $this->context->account('admin')->id_usuario;
        $index = 0;

        foreach (self::ROOMS as $faculty => $definition) {
            foreach ($definition['codes'] as $code) {
                $moment = $this->context->day('-' . (300 - $index) . ' days', sprintf('10:%02d', $index * 3));
                $capacity = 40 + 10 * $this->context->pool->int(0, 8);
                $block = rtrim($code, 'ABCD');
                $room = $this->context->clock->run($moment, function () use (
                    $service,
                    $admin,
                    $code,
                    $capacity,
                    $definition,
                    $block
                ) {
                    return $service->registrar([
                        'nro_aula' => $code,
                        'capacidad' => $capacity,
                        'ubicacion' => sprintf($definition['place'], $block, $this->context->pool->pick(self::FLOORS)),
                    ], $admin);
                });
                $this->context->rooms[$faculty][] = (int) $room->id_ambiente;
                $this->context->capacity[(int) $room->id_ambiente] = $capacity;
                $index++;
            }
        }
    }

    /** Oferta del período vigente: las materias de los semestres 1 a 5 de cada carrera. */
    private function seedOfferings(): void
    {
        $service = app(SubjectCareerAssignmentService::class);
        $admin = $this->context->account('admin')->id_usuario;
        $periodId = (int) $this->context->currentPeriod->id_gestion_periodo;
        $moment = $this->context->day('-' . $this->daysSincePeriodStart(10) . ' days', '08:30');

        $this->context->clock->run($moment, function () use ($service, $admin, $periodId) {
            foreach (self::CAREERS as $codes) {
                foreach ($codes as $code) {
                    $career = Career::query()->where('codigo', $code)->firstOrFail();

                    foreach ($this->subjectsOf((int) $career->id_carrera) as $subjectId) {
                        $service->assign($career, $subjectId, $periodId, $admin);
                    }
                }
            }
        });
    }

    private function unassignOne(): void
    {
        [$careerCode, $subjectCode] = self::UNASSIGNED;
        $career = (int) Career::query()->where('codigo', $careerCode)->value('id_carrera');
        $subject = (int) Subject::query()->where('codigo', $subjectCode)->value('id_materia');
        $periodId = (int) $this->context->currentPeriod->id_gestion_periodo;
        $admin = $this->context->account('admin2')->id_usuario;

        $moment = $this->context->day('-60 days', '15:10');
        $this->context->clock->run($moment, function () use ($career, $subject, $periodId, $admin) {
            app(SubjectCareerUnassignmentService::class)->unassign($career, $periodId, $subject, $admin);
        });
    }

    /** @return array<int, int> materias de la oferta que admiten grupos (sin la desvinculada) */
    public function offeredSubjectsOf(int $careerId): array
    {
        $isUnassignedCareer = DB::table('carrera')->where('id_carrera', $careerId)
            ->where('codigo', self::UNASSIGNED[0])->exists();
        $unassigned = (int) DB::table('materia')->where('codigo', self::UNASSIGNED[1])->value('id_materia');

        return array_values(array_diff($this->subjectsOf($careerId), $isUnassignedCareer ? [$unassigned] : []));
    }

    /** @return array<int, int> */
    public function subjectsOf(int $careerId): array
    {
        return DB::table('materia_carrera')
            ->where('id_carrera', $careerId)
            ->whereIn('nivel_semestre', ['1', '2', '3', '4', '5'])
            ->orderBy('nivel_semestre')
            ->orderBy('id_materia')
            ->pluck('id_materia')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Días entre hoy y el inicio del período vigente menos un margen; nunca negativo. */
    public function daysSincePeriodStart(int $before): int
    {
        $periodStart = (string) $this->context->currentPeriod->getRawOriginal('fecha_inicio');
        $start = $this->context->clock->at(substr($periodStart, 0, 10) . ' 00:00');

        return max(1, (int) $start->diffInDays($this->context->today()) + $before);
    }
}
