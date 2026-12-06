<?php

namespace Database\Seeders\Demo;

use App\Models\Exam;
use App\Models\User;
use App\Services\Exams\CollaboratorInvitationService;
use App\Services\Exams\ExamInvitationResponseService;
use App\Services\Exams\ExamLifecycleService;
use App\Services\Exams\ExamService;
use App\Services\Incidents\IncidentReviewService;
use Carbon\Carbon;

/**
 * Exámenes del pasado (en orden cronológico, con su día completo y la revisión de incidencias), programados
 * (con habilitados, distribución, capacidad insuficiente e invitaciones en sus cuatro estados) y cancelados.
 */
final class DemoExamsSeeder
{
    private const SLOTS = ['07:00', '09:15', '11:30', '14:15', '16:30', '18:45'];

    private const REJECTION = 'Revisé la evidencia con el auxiliar del ambiente: la hoja era el formulario '
        . 'autorizado del examen.';

    private const APPROVAL = 'Confirmado con la evidencia y el testimonio del auxiliar.';

    private DemoContext $context;
    private DemoExamFactory $factory;
    private DemoExamRunner $runner;

    /** @var array<string, int> */
    private array $groups;

    /** @var array<int, int> reportes aprobados del Docente principal, del más antiguo al más reciente */
    public array $approvedMain = [];

    /** @var array<string, int> */
    public array $examIds = [];

    /** @param array<string, int> $fixedGroups */
    public function __construct(DemoContext $context, DemoExamFactory $factory, array $fixedGroups)
    {
        $this->context = $context;
        $this->factory = $factory;
        $this->runner = new DemoExamRunner($context);
        $this->groups = $fixedGroups;
    }

    public function run(): void
    {
        $this->pastExams();
        $this->scheduledExams();
        $this->cancelledExams();
    }

    private function pastExams(): void
    {
        $teacher = $this->context->account('teacher');
        $assistant = $this->context->account('assistant');
        $specs = [
            ['key' => 'old', 'teacher' => $this->context->account('inactive'), 'group' => 'old_algebra',
                'day' => '-230 days', 'time' => '09:00', 'name' => 'Primer Parcial',
                'run' => ['incidents' => 3], 'approve' => 'inactive'],
            ['key' => 'calc_p1', 'teacher' => $teacher, 'group' => 'calc1', 'day' => '-80 days', 'time' => '09:15',
                'name' => 'Primer Parcial', 'assistant' => $assistant,
                'run' => ['incidents' => 3, 'alien' => true, 'attempt_report' => true, 'retire' => true],
                'approve' => 'main'],
            ['key' => 'calc2_p1', 'teacher' => $this->context->account('collaborator'), 'group' => 'calc2',
                'day' => '-79 days', 'time' => '09:15', 'name' => 'Primer Parcial', 'run' => ['incidents' => 2]],
            ['key' => 'bd_p1', 'teacher' => $teacher, 'group' => 'bd1', 'day' => '-70 days', 'time' => '14:15',
                'name' => 'Primer Parcial', 'run' => ['incidents' => 2, 'extend' => 15], 'approve' => 'main'],
            ['key' => 'intro_p1', 'teacher' => $teacher, 'group' => 'intro1', 'day' => '-60 days', 'time' => '11:30',
                'name' => 'Primer Parcial', 'run' => ['incidents' => 1, 'finish' => 'auto'], 'approve' => 'main'],
            ['key' => 'calc_p2', 'teacher' => $teacher, 'group' => 'calc1', 'day' => '-30 days', 'time' => '09:15',
                'name' => 'Segundo Parcial', 'assistant' => $assistant,
                'run' => ['incidents' => 3, 'close_ordinary' => true, 'late' => 2, 'alien' => true],
                'approve' => 'main'],
        ];

        foreach ($this->fillerPastSpecs(max(0, $this->context->profile->pastExams() - count($specs))) as $spec) {
            $specs[] = $spec;
        }

        usort($specs, fn (array $a, array $b) => $this->startOf($a) <=> $this->startOf($b));

        $pendingClose = [];

        foreach ($specs as $spec) {
            $pendingClose = $this->closeNeverStarted($pendingClose, $this->startOf($spec)->subMinutes(15));
            $this->runPast($spec);

            if (($spec['run']['finish'] ?? null) === 'never') {
                $pendingClose[] = $this->startOf($spec)->addMinutes(($spec['duration'] ?? 90) + 125);
            }
        }

        $this->closeNeverStarted($pendingClose, null);
    }

    /**
     * Cierre automático de los exámenes que nunca iniciaron, a su hora, si llega antes de $before (null: todos).
     *
     * @param array<int, Carbon> $pending
     * @return array<int, Carbon> los que siguen pendientes
     */
    private function closeNeverStarted(array $pending, ?Carbon $before): array
    {
        $left = [];

        foreach ($pending as $moment) {
            if ($before !== null && $moment->greaterThan($before)) {
                $left[] = $moment;

                continue;
            }

            $this->context->clock->run($moment, fn () => app(ExamLifecycleService::class)->finishExpired());
        }

        return $left;
    }

    private function runPast(array $spec): void
    {
        $teacher = $spec['teacher'];
        $groupId = is_int($spec['group']) ? $spec['group'] : $this->groups[$spec['group']];
        $start = $this->startOf($spec);
        $exam = $this->factory->create([
            'teacher' => $teacher, 'groups' => [$groupId], 'start' => $start, 'name' => $spec['name'],
            'duration' => $spec['duration'] ?? 90,
        ]);
        $options = $spec['run'] ?? [];

        $students = $this->context->groups[$groupId]['students'];
        $excluded = array_slice($students, -2);
        $this->factory->uploadEligible($exam, $teacher, $excluded, $start->copy()->subDays(2)->setTime(20, 5));
        $this->factory->distribute($exam, $teacher, $start->copy()->subDays(1)->setTime(21, 10));

        if (isset($spec['assistant'])) {
            $roomId = (int) $exam->classrooms()->value('ambiente.id_ambiente');
            $eve = $start->copy()->subDays(1)->setTime(21, 30);
            $this->factory->enableAssistant($exam, $teacher, $spec['assistant'], $roomId, $eve);
            $options['assistants'] = [$roomId => $spec['assistant']];
        }

        $reports = $this->runner->run($exam, $teacher, $options);
        $this->examIds[$spec['key'] ?? 'past-' . $exam->id_examen] = (int) $exam->id_examen;
        $this->review($teacher, $reports, $start, $spec['approve'] ?? null, $spec['key'] ?? '');
    }

    /** Revisión del Docente al día siguiente: aprueba la mayoría, rechaza una y deja pendiente la última reciente. */
    private function review(User $teacher, array $reports, Carbon $start, ?string $bucket, string $key): void
    {
        $service = app(IncidentReviewService::class);

        foreach ($reports as $index => $reportId) {
            if ($key === 'calc_p2' && $index === count($reports) - 1) {
                continue;
            }

            $reject = $index === 1 && in_array($key, ['calc_p1', 'calc2_p1'], true);
            $moment = $start->copy()->addDay()->setTime(10, 5 + $index * 6);

            $this->context->clock->run($moment, function () use ($service, $teacher, $reportId, $reject) {
                $reject
                    ? $service->reject($teacher->id_usuario, 'estudiante-' . $reportId, self::REJECTION)
                    : $service->approve(
                        $teacher->id_usuario,
                        'estudiante-' . $reportId,
                        $this->context->pool->chance(50) ? self::APPROVAL : null
                    );
            });

            if (! $reject && $bucket === 'main') {
                $this->approvedMain[] = $reportId;
            }
        }
    }

    private function scheduledExams(): void
    {
        $teacher = $this->context->account('teacher');
        $guest = $this->context->account('guest');
        $collaborator = $this->context->account('collaborator');

        $editable = $this->scheduled($teacher, 'intro1', '+3 days', '09:15', 'Segundo Parcial', ['rooms' => 2]);
        $excluded = array_slice($this->context->groups[$this->groups['intro1']]['students'], -3);
        $this->factory->uploadEligible($editable, $teacher, $excluded, $this->context->day('-1 day', '19:40'));
        $this->factory->distribute($editable, $teacher, $this->context->day('-1 day', '20:05'));
        $this->invite($editable, $teacher, $guest, 'accept', false);

        $practice = $this->scheduled($teacher, 'calc1', '+5 days', '11:30', 'Práctica Evaluada', []);
        $this->invite($practice, $teacher, $collaborator, 'accept', true, [$this->groups['calc2']]);

        $this->scheduled($teacher, 'bd1', '+7 days', '14:15', 'Examen Final', ['rooms' => 1, 'short' => true]);
        $final = $this->scheduled($teacher, 'calc1', '+10 days', '09:15', 'Examen Final', ['rooms' => 2]);
        $this->invite($final, $teacher, $collaborator, 'pending', false);
        $introFinal = $this->scheduled($teacher, 'intro1', '+12 days', '16:30', 'Examen Final', []);
        $this->invite($introFinal, $teacher, $guest, 'reject', false);
        $this->scheduled($guest, 'guest', '+4 days', '14:15', 'Primer Parcial', []);

        $fillers = max(0, $this->context->profile->scheduledExams() - 6);

        foreach ($this->fillerGroups() as $index => $groupId) {
            if ($index >= $fillers) {
                break;
            }

            $owner = $this->owner($groupId);
            $day = '+' . (2 + ($index % 20)) . ' days';
            $slot = self::SLOTS[$index % count(self::SLOTS)];
            $this->scheduled($owner, $groupId, $day, $slot, DemoExamFactory::NAMES[$index % 3], []);
        }
    }

    private function cancelledExams(): void
    {
        $teacher = $this->context->account('teacher');
        $practice = $this->scheduled($teacher, 'bd1', '+8 days', '07:00', 'Práctica Evaluada', []);
        $this->cancel($practice, $teacher, $this->context->day('-1 day', '17:20'));

        $fillers = array_slice($this->fillerGroups(), 0, max(0, $this->context->profile->cancelledExams() - 1));

        foreach ($fillers as $index => $groupId) {
            $owner = $this->owner($groupId);
            $exam = $this->scheduled($owner, $groupId, '+' . (15 + $index) . ' days', '18:45', 'Segunda Instancia', []);
            $this->cancel($exam, $owner, $this->context->day('-' . (1 + $index % 3) . ' days', '12:40'));
        }
    }

    /** @param int|string $group */
    private function scheduled(User $teacher, $group, string $day, string $time, string $name, array $extra): Exam
    {
        $groupId = is_int($group) ? $group : $this->groups[$group];
        $start = $this->context->day($day, $time);

        return $this->factory->create($extra + [
            'teacher' => $teacher, 'groups' => [$groupId], 'start' => $start, 'name' => $name,
            'created' => $this->context->day(
                '-' . $this->context->pool->int(5, 9) . ' days',
                '18:' . $this->context->pool->int(10, 55)
            ),
        ]);
    }

    private function cancel(Exam $exam, User $teacher, Carbon $moment): void
    {
        $this->context->clock->run(
            $moment,
            fn () => app(ExamService::class)->cancel($exam->fresh(), $teacher->id_usuario)
        );
    }

    /** @param array<int, int> $groupIds */
    public function invite(
        Exam $exam,
        User $teacher,
        User $invited,
        string $answer,
        bool $allowGroups,
        array $groupIds = []
    ): void
    {
        $sent = $this->context->day('-' . $this->context->pool->int(2, 4) . ' days', '20:15');
        $invitation = $this->context->clock->run($sent, function () use ($exam, $teacher, $invited, $allowGroups) {
            return app(CollaboratorInvitationService::class)->send(
                $exam->fresh(),
                $teacher->id_usuario,
                $invited->id_usuario,
                $allowGroups,
                $allowGroups
            );
        });

        if ($answer === 'pending') {
            return;
        }

        $answeredAt = $sent->copy()->addHours(14);
        $this->context->clock->run($answeredAt, function () use ($invitation, $invited, $answer, $groupIds) {
            $service = app(ExamInvitationResponseService::class);
            $answer === 'accept'
                ? $service->accept((int) $invitation->getKey(), $invited->id_usuario, $groupIds)
                : $service->reject((int) $invitation->getKey(), $invited->id_usuario);
        });
    }

    private function fillerPastSpecs(int $count): array
    {
        $groups = $this->fillerGroups();
        $specs = [];
        $daysBack = (new DemoCatalogSeeder($this->context))->daysSincePeriodStart(-14);

        for ($i = 0; $i < $count && $groups !== []; $i++) {
            $groupId = $groups[$i % count($groups)];
            $offset = 3 + intdiv($i * max(1, $daysBack - 5), max(1, $count));
            $specs[] = [
                'teacher' => $this->owner($groupId), 'group' => $groupId, 'day' => '-' . $offset . ' days',
                'time' => self::SLOTS[$i % count(self::SLOTS)], 'name' => DemoExamFactory::NAMES[$i % 3],
                'run' => [
                    'incidents' => $i % 4 === 0 ? 1 : 0,
                    'present' => 78 + ($i * 7) % 16,
                    'finish' => $i === 2 ? 'never' : ($i % 9 === 4 ? 'auto' : 'manual'),
                ],
            ];
        }

        return $specs;
    }

    /** @return array<int, int> grupos con nómina de los docentes de relleno */
    private function fillerGroups(): array
    {
        $fixed = array_flip($this->groups);
        $ids = [];

        foreach ($this->context->groups as $groupId => $group) {
            if (! isset($fixed[$groupId]) && $group['roster'] && $group['students'] !== []) {
                $ids[] = $groupId;
            }
        }

        return $ids;
    }

    private function owner(int $groupId): User
    {
        foreach (array_merge(array_values($this->context->accounts), $this->context->teachers) as $user) {
            if ($user->id_usuario === $this->context->groups[$groupId]['teacher']) {
                return $user;
            }
        }

        return $this->context->account('teacher');
    }

    private function startOf(array $spec): Carbon
    {
        return $this->context->day($spec['day'], $spec['time']);
    }
}
