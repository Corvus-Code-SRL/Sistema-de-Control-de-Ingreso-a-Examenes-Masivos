<?php

namespace Database\Seeders\Demo;

use App\Services\RiskCenter\Academic\RectificationExpiryService;
use App\Services\RiskCenter\Academic\RectificationRequestService;
use Illuminate\Support\Facades\DB;

/**
 * Casos de rectificación de la Central de riesgo con RectificationRequestService y RectificationExpiryService:
 * pendiente, rechazada una y dos veces, vencida, rectificada y registros activos sin solicitud. El caso del
 * aprobador inactivo lo deja DemoAccountsSeeder::retireInactiveTeacher (rol docente cerrado hace 199 días).
 */
final class DemoRiskCenterSeeder
{
    private const REASONS = [
        'El docente confirmó por correo que la falta corresponde a otro estudiante con el mismo apellido.',
        'La evidencia adjunta pertenece a otro examen; el registro se aprobó por error al revisar el lote.',
        'El estudiante presentó una resolución de la Dirección de Carrera que anula el reporte.',
    ];

    private const REJECTIONS = [
        'Revisé otra vez la evidencia con el auxiliar del ambiente: la falta está bien registrada.',
        'La resolución citada no se refiere a este examen. El registro se mantiene.',
    ];

    private DemoContext $context;
    private RectificationRequestService $requests;
    private DemoImages $images;

    public function __construct(DemoContext $context)
    {
        $this->context = $context;
        $this->requests = app(RectificationRequestService::class);
        $this->images = new DemoImages();
    }

    /** @param array<int, int> $approvedReports reportes aprobados por el Docente principal */
    public function run(array $approvedReports): void
    {
        $records = array_values(array_filter(array_map(fn (int $reportId) => (int) DB::table('central_riesgo')
            ->where('id_reporte_est', $reportId)->value('id_cr_estudiante'), $approvedReports)));

        if (count($records) < 5) {
            $this->context->notes['central'] = 'Solo hubo ' . count($records)
                . ' registros aprobados del Docente principal; faltan casos de rectificación.';
        }

        [$twice, $rectified, $expired, $once, $pending] = array_pad($records, 5, null);

        if ($twice !== null) {
            $this->rejected($twice, -20, false);
            $this->rejected($twice, -12, true);
        }

        if ($rectified !== null) {
            $request = $this->send($rectified, -15);
            $this->answer(-14, fn () => $this->requests->accept((int) $request->getKey(), $this->teacherId()));
        }

        if ($expired !== null) {
            $this->send($expired, -9);
            app(RectificationExpiryService::class)->expireDue();
        }

        if ($once !== null) {
            $this->rejected($once, -6, true);
        }

        if ($pending !== null) {
            $this->send($pending, -2);
        }
    }

    private function rejected(int $recordId, int $daysAgo, bool $withImage): void
    {
        $request = $this->send($recordId, $daysAgo);
        $image = $withImage ? $this->images->rejectionNote() : null;
        $this->answer($daysAgo + 1, function () use ($request, $image) {
            return $this->requests->reject(
                (int) $request->getKey(),
                $this->teacherId(),
                $this->context->pool->pick(self::REJECTIONS),
                $image
            );
        });
    }

    private function send(int $recordId, int $daysAgo)
    {
        $moment = $this->context->day($daysAgo . ' days', '09:' . $this->context->pool->int(10, 50));

        return $this->context->clock->run($moment, function () use ($recordId) {
            return $this->requests->send(
                $recordId,
                $this->context->account('admin')->id_usuario,
                $this->context->pool->pick(self::REASONS)
            );
        });
    }

    private function answer(int $daysAgo, callable $work): void
    {
        $moment = $this->context->day($daysAgo . ' days', '16:' . $this->context->pool->int(10, 50));
        $this->context->clock->run($moment, $work);
    }

    private function teacherId(): string
    {
        return $this->context->account('teacher')->id_usuario;
    }
}
