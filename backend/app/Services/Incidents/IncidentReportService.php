<?php

namespace App\Services\Incidents;

use App\Exceptions\Exams\ExamStateException;
use App\Models\Action;
use App\Models\EntryAttempt;
use App\Models\Exam;
use App\Models\StudentReport;
use App\Models\User;
use App\Services\EntryControl\CloseOrdinaryEntryService;
use App\Services\EntryControl\EntryAccessService;
use App\Services\EntryControl\EntryControlSnapshotService;
use App\Services\EntryControl\LateEntryAccessService;
use App\Services\Security\AuditLogService;
use App\Support\ReportStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

/**
 * Crea el reporte pendiente de un intento rechazado, del control de ingreso (HU-032) o del
 * ingreso con retraso (HU-037); la aprobación pertenece a la HU-045.
 */
class IncidentReportService
{
    public const LATE_ENTRY_NOT_IN_PROGRESS_MESSAGE =
        'El examen no está en curso; ya no se pueden reportar intentos del ingreso con retraso.';

    private EntryAccessService $access;
    private EntryControlSnapshotService $snapshots;
    private LateEntryAccessService $lateEntryAccess;
    private AuditLogService $audit;
    private ReportEvidenceService $evidence;

    public function __construct(
        EntryAccessService $access,
        EntryControlSnapshotService $snapshots,
        LateEntryAccessService $lateEntryAccess,
        AuditLogService $audit,
        ReportEvidenceService $evidence
    ) {
        $this->access = $access;
        $this->snapshots = $snapshots;
        $this->lateEntryAccess = $lateEntryAccess;
        $this->audit = $audit;
        $this->evidence = $evidence;
    }

    /** @param \Illuminate\Http\UploadedFile[] $files */
    public function reportAttempt(
        int $examId,
        int $attemptId,
        array $input,
        array $files,
        User $actor
    ): StudentReport {
        $files = $this->evidence->prepare($files);
        $paths = [];

        try {
            $report = DB::transaction(function () use ($examId, $attemptId, $input, $files, $actor, &$paths) {
                $exam = Exam::query()->whereKey($examId)->lockForUpdate()->firstOrFail();
                $this->access->assertCanControl($exam, $actor);

                if (! CloseOrdinaryEntryService::isOpen($exam)) {
                    throw new ExamStateException('El control de ingreso no está abierto.');
                }

                $attempt = EntryAttempt::query()
                    ->where('id_examen', $examId)
                    ->whereKey($attemptId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->access->assertCanControlRoom($exam, (int) $attempt->id_ambiente, $actor);

                return $this->createAttemptReport($attempt, $input, $files, $actor, $paths);
            });
        } catch (Throwable $exception) {
            throw $this->failureAfterCleanup($exception, $paths);
        }

        $this->snapshots->setPendingReport($examId, (int) $report->id_estudiante, (int) $report->id_reporte_est, true);

        return $report;
    }

    /**
     * Reporta un intento rechazado en el ingreso con retraso. La única guarda de tiempo es el
     * estado EN_CURSO, como en HU-042: se puede reportar aunque ya pasó el fin programado.
     *
     * @param array{id_tipo_falta: int, descripcion: string} $input
     * @param \Illuminate\Http\UploadedFile[] $files
     */
    public function reportLateEntryAttempt(
        int $examId,
        int $attemptId,
        array $input,
        array $files,
        User $actor
    ): StudentReport {
        $files = $this->evidence->prepare($files);
        $paths = [];

        try {
            return DB::transaction(function () use ($examId, $attemptId, $input, $files, $actor, &$paths) {
                $exam = Exam::query()->whereKey($examId)->lockForUpdate()->firstOrFail();
                $access = $this->lateEntryAccess->resolve($exam, $actor);

                if ($exam->estado !== Exam::EN_CURSO) {
                    throw new ExamStateException(self::LATE_ENTRY_NOT_IN_PROGRESS_MESSAGE);
                }

                $attempt = EntryAttempt::query()
                    ->where('id_examen', $examId)
                    ->whereKey($attemptId)
                    ->lockForUpdate()
                    ->firstOrFail();

                // El auxiliar solo reporta los intentos de su ambiente; el docente, los de cualquiera.
                $this->lateEntryAccess->controlRoom($exam, $access, (int) $attempt->id_ambiente);

                return $this->createAttemptReport($attempt, $input, $files, $actor, $paths);
            });
        } catch (Throwable $exception) {
            throw $this->failureAfterCleanup($exception, $paths);
        }
    }

    /**
     * Valida el intento y crea el reporte con sus evidencias y la bitácora. `$paths` queda
     * con las rutas subidas para que quien llama las borre si la transacción falla.
     *
     * @param array{id_tipo_falta: int, descripcion: string} $input
     * @param \Illuminate\Http\UploadedFile[] $files
     * @param string[] $paths
     */
    private function createAttemptReport(
        EntryAttempt $attempt,
        array $input,
        array $files,
        User $actor,
        array &$paths
    ): StudentReport {
        if ($attempt->id_estudiante === null) {
            throw ValidationException::withMessages([
                'estudiante' => ['Solo se puede reportar un intento con estudiante identificado.'],
            ]);
        }

        if ($attempt->studentReport()->exists()) {
            $this->rejectDuplicate();
        }

        if (! Action::query()->where('operacion', 'CREAR')->exists()) {
            throw new LogicException('Falta la acción CREAR requerida por la bitácora.');
        }

        $this->evidence->upload($files, $paths);

        $report = StudentReport::create([
            'id_estudiante' => $attempt->id_estudiante,
            'id_examen' => $attempt->id_examen,
            'id_intento' => $attempt->id_intento,
            'origen' => 'CONTROL_INGRESO',
            'id_tipo_falta' => $input['id_tipo_falta'],
            'id_usuario_reportante' => $actor->id_usuario,
            'descripcion' => trim($input['descripcion']),
            'evidencia_url' => $paths[0] ?? null,
            'evidencia_public_id' => $paths[0] ?? null,
            'estado' => ReportStatus::PENDING,
            'fecha_reporte' => now('UTC'),
        ]);

        $this->evidence->record((int) $report->id_reporte_est, $paths);

        // La bitácora guarda cuántos archivos llegaron, nunca sus rutas.
        $logged = Arr::except($report->toArray(), ['evidencia_url', 'evidencia_public_id']);
        $logged['cantidad_fotos'] = count($paths);
        $this->audit->registrar('CREAR', 'reporte_estudiante', null, $logged, $actor->id_usuario);

        return $report;
    }

    /**
     * Borra las evidencias subidas y traduce el choque del índice único en «ya reportado»; si no,
     * devuelve la excepción original para que quien llama la relance.
     *
     * @param string[] $paths
     */
    private function failureAfterCleanup(Throwable $exception, array $paths): Throwable
    {
        $this->evidence->discard($paths);

        if (
            $exception instanceof QueryException
            && ($exception->errorInfo[0] ?? null) === '23505'
            && strpos($exception->getMessage(), 'unq_reporte_estudiante_id_intento') !== false
        ) {
            $this->rejectDuplicate();
        }

        return $exception;
    }

    private function rejectDuplicate(): void
    {
        throw ValidationException::withMessages(['id_intento' => ['Este intento ya fue reportado.']]);
    }
}
