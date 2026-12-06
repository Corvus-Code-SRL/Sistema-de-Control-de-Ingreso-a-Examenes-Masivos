<?php

namespace Database\Seeders\Demo;

use App\Models\Career;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\Academic\AssistantService;
use App\Services\Academic\GroupService;
use App\Services\Academic\Importers\StudentRosterConfirmationService;
use App\Services\Academic\Importers\StudentRosterPreviewService;
use App\Services\Academic\StudentCiService;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;

/**
 * Grupos (GroupService), nóminas por la carga real de CSV (StudentRosterPreviewService y
 * StudentRosterConfirmationService), CI cifrado (StudentCiService) y auxiliares fijos (AssistantService).
 *
 * Escritura directa: el correo institucional del estudiante (example.test), porque la nómina no lo trae y no
 * hay Service que lo cargue.
 */
final class DemoGroupsSeeder
{
    /** Peso de cada carrera en la población de estudiantes. */
    private const CAREER_WEIGHTS = [
        '411702' => 25, '134111' => 15, '309801' => 10, '320902' => 10,
        '059801' => 10, '089801' => 10, '240101' => 10, '251302' => 10,
    ];

    /** Grupos fijos: clave => [cuenta, carrera, materia, número, carreras adicionales, con nómina]. */
    private const FIXED = [
        'calc1' => ['teacher', '411702', '2008054', '1', ['134111'], true],
        'calc2' => ['collaborator', '411702', '2008054', '2', [], true],
        'bd1' => ['teacher', '411702', '2010015', '1', [], true],
        'intro1' => ['teacher', '411702', '2010010', '1', [], true],
        'intro3' => ['teacher', '411702', '2010010', '3', [], false],
        'guest' => ['guest', '134111', '2010010', '1', [], true],
        'old_algebra' => ['inactive', '411702', '2008019', '1', [], true],
    ];

    /** Años de ingreso, con más peso en los recientes. */
    private const ADMISSION_YEARS = [2019, 2020, 2021, 2022, 2022, 2023, 2023, 2024, 2024, 2025, 2025, 2026];

    private DemoContext $context;

    /** @var array<string, array<int, array{sis: string, ci: string, person: array, career: string}>> */
    private array $population = [];

    /** @var array<string, int> */
    public array $fixedGroups = [];

    /** @var array<string, int> */
    private array $careerIds = [];

    /** @var array<int, array<string, true>> códigos SIS ya inscritos por materia */
    private array $takenBySubject = [];

    public function __construct(DemoContext $context)
    {
        $this->context = $context;
    }

    public function run(): void
    {
        $this->buildPopulation();

        foreach (self::FIXED as $key => [$account, $career, $subject, $number, $extra, $roster]) {
            $start = $key === 'old_algebra' ? '-250 days' : null;
            $this->fixedGroups[$key] = $this->createGroup(
                $this->context->account($account),
                $career,
                $subject,
                $number,
                $extra,
                $roster,
                $start
            );
        }

        $this->createFillerGroups();
        $this->assignAssistants();
    }

    private function buildPopulation(): void
    {
        $total = $this->context->profile->students;

        foreach (self::CAREER_WEIGHTS as $career => $weight) {
            $this->careerIds[$career] = (int) Career::query()->where('codigo', $career)->value('id_carrera');
            $count = max(8, intdiv($total * $weight, 100));

            for ($i = 0; $i < $count; $i++) {
                $year = $this->context->pool->pick(self::ADMISSION_YEARS);
                $this->population[$career][] = [
                    'sis' => $this->context->pool->studentSis($year),
                    'ci' => $this->context->pool->ci(),
                    'person' => $this->context->pool->person(),
                    'career' => $career,
                ];
            }
        }
    }

    private function createFillerGroups(): void
    {
        $count = max(1, $this->context->profile->groups - count(self::FIXED));
        $teachers = $this->context->teachers;
        $careers = array_keys(self::CAREER_WEIGHTS);
        $catalog = new DemoCatalogSeeder($this->context);
        $taken = [];

        foreach (self::FIXED as [, , $subject, $number]) {
            $taken[$subject][$number] = true;
        }

        for ($i = 0; $i < $count; $i++) {
            $career = $careers[$i % count($careers)];
            $subjects = $catalog->offeredSubjectsOf($this->careerIds[$career]);
            $subjectId = $subjects[intdiv($i, count($careers)) % count($subjects)];
            $subjectCode = (string) Subject::query()->whereKey($subjectId)->value('codigo');
            // El número de grupo no se repite dentro de la materia, aunque la materia sea de varias carreras.
            $number = 1;

            while (isset($taken[$subjectCode][(string) $number])) {
                $number++;
            }

            $number = (string) $number;
            $taken[$subjectCode][$number] = true;

            if ($teachers === []) {
                break;
            }

            $this->createGroup($teachers[$i % count($teachers)], $career, $subjectCode, $number, [], true, null);
        }
    }

    /** @param array<int, string> $extraCareers */
    private function createGroup(
        User $teacher,
        string $career,
        string $subjectCode,
        string $number,
        array $extraCareers,
        bool $withRoster,
        ?string $start
    ): int {
        $careerId = $this->careerIds[$career] ?? (int) Career::query()->where('codigo', $career)->value('id_carrera');
        $subjectId = (int) Subject::query()->where('codigo', $subjectCode)->value('id_materia');
        $created = $this->context->day(
            $start ?? '-' . (118 - $this->context->pool->int(0, 12)) . ' days',
            '10:' . $this->context->pool->int(10, 59)
        );
        $extraIds = array_map(fn ($code) => $this->careerIds[$code], $extraCareers);

        $group = $this->context->clock->run($created, function () use (
            $teacher,
            $careerId,
            $subjectId,
            $number,
            $extraIds
        ) {
            return app(GroupService::class)->storeGroup([
                'id_carrera' => $careerId,
                'id_materia' => $subjectId,
                'num_grupo' => $number,
                'id_periodo' => (int) $this->context->currentPeriod->id_gestion_periodo,
                'carreras_adicionales' => $extraIds,
            ], $teacher->id_usuario);
        });
        $groupId = (int) $group['group']->id_grupo;

        $this->context->groups[$groupId] = [
            'teacher' => $teacher->id_usuario,
            'career' => $careerId,
            'subject' => $subjectId,
            'faculty' => $this->facultyOf($career),
            'careers' => array_merge([$careerId], $extraIds),
            'students' => [],
            'roster' => $withRoster,
        ];

        if ($withRoster) {
            $members = $this->membersFor(array_merge([$career], $extraCareers), $subjectId);
            if ($members !== []) {
                $this->uploadRoster($groupId, $teacher, $members, $created->copy()->addDay()->setTime(19, 30));
            }
        }

        return $groupId;
    }

    /**
     * Estudiantes de esas carreras que todavía no cursan la materia en otro grupo: un estudiante está en un
     * solo grupo por materia.
     *
     * @param array<int, string> $careers
     */
    private function membersFor(array $careers, int $subjectId): array
    {
        $pool = [];

        foreach ($careers as $career) {
            foreach ($this->population[$career] ?? [] as $member) {
                if (! isset($this->takenBySubject[$subjectId][$member['sis']])) {
                    $pool[] = $member;
                }
            }
        }

        if ($pool === []) {
            return [];
        }

        $size = min(count($pool), max(12, min(42, (int) round(count($pool) * 0.55))));
        $members = [];
        $taken = [];

        while (count($members) < $size) {
            $index = $this->context->pool->int(0, count($pool) - 1);

            if (! isset($taken[$index])) {
                $taken[$index] = true;
                $members[] = $pool[$index];
                $this->takenBySubject[$subjectId][$pool[$index]['sis']] = true;
            }
        }

        return $members;
    }

    public function uploadRoster(int $groupId, User $teacher, array $members, Carbon $moment): void
    {
        $path = storage_path('app/demo/nomina-' . $groupId . '.csv');
        File::ensureDirectoryExists(dirname($path));
        $lines = ['Estudiante,Apellidos,Nombres,Carrera'];

        foreach ($members as $member) {
            $person = $member['person'];
            $lines[] = implode(',', [
                $member['sis'],
                $person['apellido_paterno'] . ' ' . $person['apellido_materno'],
                $person['nombre'],
                $member['career'],
            ]);
        }

        File::put($path, implode("\n", $lines) . "\n");

        $this->context->clock->run($moment, function () use ($groupId, $teacher, $path) {
            $preview = app(StudentRosterPreviewService::class)->generate($groupId, $path, 'csv', $teacher->id_usuario);
            app(StudentRosterConfirmationService::class)->confirm($groupId, $preview->token(), $teacher->id_usuario);
        });
        File::delete($path);

        foreach ($members as $member) {
            $student = Student::query()->where('cod_sis', $member['sis'])->firstOrFail();
            $id = (int) $student->id_estudiante;
            $this->context->groups[$groupId]['students'][] = $id;

            if (isset($this->context->students[$id])) {
                continue;
            }

            $this->context->students[$id] = [
                'cod_sis' => $member['sis'],
                'career' => $this->careerIds[$member['career']],
            ];
            $student->forceFill(['correo_institucional' => $this->context->pool->email($member['person'])])->save();

            // El 15 % queda sin CI registrado: la ficha del control muestra «· sin CI registrado».
            if ($this->context->pool->chance(85)) {
                app(StudentCiService::class)->captureCi($student, $member['ci']);
                $this->context->students[$id]['ci'] = $member['ci'];
            }
        }
    }

    /** Auxiliares fijos de los grupos: los demo del Docente principal y los de relleno repartidos. */
    private function assignAssistants(): void
    {
        $service = app(AssistantService::class);
        $moment = $this->context->day('-100 days', '12:15');
        $mainGroups = [$this->fixedGroups['calc1'], $this->fixedGroups['bd1'], $this->fixedGroups['intro1']];

        $this->context->clock->run($moment, function () use ($service, $mainGroups) {
            $teacher = $this->context->account('teacher')->id_usuario;
            $service->addToGroups($this->context->account('assistant')->id_usuario, $mainGroups, $teacher);
            $service->addToGroups($this->context->account('assistant2')->id_usuario, [$mainGroups[0]], $teacher);

            foreach (array_slice($this->context->assistants, 0, 2) as $assistant) {
                $service->addToGroups($assistant->id_usuario, [$mainGroups[1]], $teacher);
            }

            $index = 0;
            $fillers = $this->context->assistants;

            foreach ($this->context->groups as $groupId => $group) {
                if ($fillers === [] || $group['teacher'] === $teacher || ! $this->isTeacher($group['teacher'])) {
                    continue;
                }

                $service->addToGroups($fillers[$index++ % count($fillers)]->id_usuario, [$groupId], $group['teacher']);
            }
        });
    }

    private function isTeacher(string $userId): bool
    {
        foreach ($this->context->teachers as $teacher) {
            if ($teacher->id_usuario === $userId) {
                return true;
            }
        }

        return false;
    }

    private function facultyOf(string $career): string
    {
        foreach (DemoCatalogSeeder::CAREERS as $faculty => $codes) {
            if (in_array($career, $codes, true)) {
                return $faculty;
            }
        }

        return 'FCYT';
    }

    /** Estudiantes de una carrera que existen en el poblado pero no están en el grupo (para el excepcional). */
    public function careerId(string $code): int
    {
        return $this->careerIds[$code];
    }
}
