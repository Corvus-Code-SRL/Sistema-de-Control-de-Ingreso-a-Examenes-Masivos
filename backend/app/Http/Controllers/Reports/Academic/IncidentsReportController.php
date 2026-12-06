<?php

namespace App\Http\Controllers\Reports\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\Academic\IncidentsReportRequest;
use App\Http\Resources\Reports\Academic\IncidentsReportResource;
use App\Services\Reports\Academic\IncidentsReportExcelService;
use App\Services\Reports\Academic\IncidentsReportPdfService;
use App\Services\Reports\Academic\IncidentsReportService;
use App\Support\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * HU-063: consulta y descarga (PDF y Excel) del reporte de incidencias.
 */
class IncidentsReportController extends Controller
{
    private IncidentsReportService $report;

    private IncidentsReportPdfService $pdf;

    private IncidentsReportExcelService $excel;

    private CurrentUser $currentUser;

    public function __construct(
        IncidentsReportService $report,
        IncidentsReportPdfService $pdf,
        IncidentsReportExcelService $excel,
        CurrentUser $currentUser
    ) {
        $this->report = $report;
        $this->pdf = $pdf;
        $this->excel = $excel;
        $this->currentUser = $currentUser;
    }

    /** GET /api/reportes/incidencias */
    public function index(IncidentsReportRequest $request): AnonymousResourceCollection
    {
        $result = $this->report->paginate($request->validated());

        return IncidentsReportResource::collection($result['data'])
            ->additional(['meta' => $result['meta']]);
    }

    /** GET /api/reportes/incidencias/pdf */
    public function pdf(IncidentsReportRequest $request): Response
    {
        $file = $this->pdf->render($this->report->export($request->validated()), $this->currentUser->id());

        return $this->download($file, 'application/pdf');
    }

    /** GET /api/reportes/incidencias/excel */
    public function excel(IncidentsReportRequest $request): Response
    {
        $file = $this->excel->render($this->report->export($request->validated()));

        return $this->download($file, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    private function download(array $file, string $type): Response
    {
        return response($file['contenido'], 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="' . $file['nombre_archivo'] . '"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
