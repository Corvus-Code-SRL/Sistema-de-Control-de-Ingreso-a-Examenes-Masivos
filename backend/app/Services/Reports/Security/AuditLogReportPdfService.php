<?php

namespace App\Services\Reports\Security;

use App\Support\Reports\ReportBuilder;
use App\Support\Reports\ReportPdf;
use Illuminate\Support\Carbon;

/**
 * HU-068: genera el reporte de bitácora en PDF con el formato estándar de reportes.
 *
 * Secciones: resumen, totales por acción y detalle de operaciones (de la más reciente a la más antigua).
 */
class AuditLogReportPdfService
{
    private const SUMMARY_COLUMNS = [
        ['titulo' => 'Concepto', 'ancho' => 150.9],
        ['titulo' => 'Cantidad', 'ancho' => 30, 'alinear' => 'der'],
    ];

    private const ACTION_COLUMNS = [
        ['titulo' => 'Acción', 'ancho' => 120.9],
        ['titulo' => 'Cantidad', 'ancho' => 30, 'alinear' => 'der'],
        ['titulo' => '%', 'ancho' => 30, 'alinear' => 'der'],
    ];

    private const DETAIL_COLUMNS = [
        ['titulo' => 'Fecha y hora', 'ancho' => 26],
        ['titulo' => 'Usuario', 'ancho' => 44],
        ['titulo' => 'Cód. SIS', 'ancho' => 18],
        ['titulo' => 'Acción', 'ancho' => 30],
        ['titulo' => 'Módulo', 'ancho' => 26],
        ['titulo' => 'Registro afectado', 'ancho' => 36.9],
    ];

    private ReportPdf $pdf;

    public function __construct(ReportPdf $pdf)
    {
        $this->pdf = $pdf;
    }

    /**
     * @return array{nombre_archivo: string, contenido: string}
     */
    public function render(array $report, ?string $userId): array
    {
        $filters = $report['filtros'];

        return $this->pdf->render(
            $this->document($report, $userId),
            'reporte-bitacora-'
                . str_replace('-', '', $filters['desde'])
                . '-'
                . str_replace('-', '', $filters['hasta'])
                . '.pdf'
        );
    }

    /** Datos de la vista; las pruebas los usan para revisar el HTML sin generar el PDF. */
    public function document(array $report, ?string $userId): array
    {
        $filters = $report['filtros'];
        $header = $report['cabecera'];

        return $this->pdf->document([
            'titulo' => 'Reporte de bitácora',
            'subtitulo' => 'Operaciones registradas en SCIEM',
            'rango' => 'Del ' . $this->date($filters['desde']) . ' al ' . $this->date($filters['hasta']),
            'parametros' => [
                [
                    'Usuario' => $filters['q'] ?? 'Todos',
                    'Acción' => $header['accion'],
                    'Módulo' => $header['modulo'],
                ],
                ['Generado por' => $header['generado_por']],
            ],
        ], $this->body($report), $userId);
    }

    private function body(array $report): ReportBuilder
    {
        $totals = $report['totales'];
        $total = (int) $totals['total_operaciones'];
        $body = new ReportBuilder();

        $body->section('1. Resumen de operaciones')
            ->table(self::SUMMARY_COLUMNS)
            ->row(['Usuarios distintos', (string) $totals['total_usuarios']])
            ->totalRow(['Total de operaciones', (string) $total]);

        $body->section('2. Totales por acción')->table(self::ACTION_COLUMNS);

        foreach ($totals['por_accion'] as $action) {
            $body->row([
                $action['etiqueta'],
                (string) $action['total'],
                $this->percent((int) $action['total'], $total),
            ]);
        }

        $body->totalRow(['Total de operaciones', (string) $total, $total > 0 ? '100%' : '0%']);

        $this->detail($body, $report['registros']);

        return $body->end();
    }

    /** El detalle llega como generador (se lee por lotes): se mira una fila adelante para marcar la última. */
    private function detail(ReportBuilder $body, iterable $entries): void
    {
        $body->section('3. Detalle de operaciones')->table(self::DETAIL_COLUMNS);

        $timezone = (string) config('sciem.zona_horaria', 'America/La_Paz');
        $pending = null;
        $count = 0;

        foreach ($entries as $entry) {
            if ($pending !== null) {
                $body->row($pending);
            }

            $pending = [
                Carbon::parse($entry['fecha_hora'])->setTimezone($timezone)->format('d/m/Y H:i'),
                $entry['usuario']['etiqueta'],
                $entry['usuario']['cod_sis'] ?? '—',
                $entry['accion']['etiqueta'],
                $entry['modulo']['etiqueta'],
                $entry['registro']['descripcion'],
            ];
            $count++;
        }

        if ($pending === null) {
            $body->emptyNotice('No se encontraron operaciones para los filtros seleccionados');

            return;
        }

        $body->row($pending, 'reporte')->total('TOTAL DE OPERACIONES:', $count);
    }

    private function percent(int $value, int $total): string
    {
        return $total > 0 ? number_format($value / $total * 100, 1) . '%' : '0%';
    }

    private function date(string $value): string
    {
        return Carbon::parse($value)->format('d/m/Y');
    }
}
