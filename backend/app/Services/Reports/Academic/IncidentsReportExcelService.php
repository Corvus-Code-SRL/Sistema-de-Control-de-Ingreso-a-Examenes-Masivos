<?php

namespace App\Services\Reports\Academic;

use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * HU-063: reporte de incidencias en Excel, con el mismo orden que el PDF: cada tipo con sus filas y su total, y
 * el total general. Una segunda hoja trae el detalle plano (una fila por incidencia) para filtrar u ordenar.
 *
 * Todo texto se escribe como cadena explícita: un nombre que empiece con «=» no debe ejecutarse como fórmula.
 */
class IncidentsReportExcelService
{
    private const HEADER_FILL = 'D8ECEE';
    private const TITLE_COLOR = '05383E';

    private IncidentsReportPdfService $pdf;

    public function __construct(IncidentsReportPdfService $pdf)
    {
        $this->pdf = $pdf;
    }

    /**
     * @return array{nombre_archivo: string, contenido: string}
     */
    public function render(array $report): array
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()->setTitle('Reporte de incidencias');

        $this->reportSheet($spreadsheet->getActiveSheet(), $report);
        $this->detailSheet($spreadsheet->createSheet(), $report);
        $spreadsheet->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');
        $content = (string) ob_get_clean();
        $spreadsheet->disconnectWorksheets();

        return [
            'nombre_archivo' => $this->pdf->fileName($report['cabecera'], 'xlsx'),
            'contenido' => $content,
        ];
    }

    private function reportSheet(Worksheet $sheet, array $report): void
    {
        $sheet->setTitle('Incidencias');
        $header = $report['cabecera'];
        $oneCareer = $header['una_carrera'];

        $this->cell($sheet, 1, 1, 'REPORTE DE INCIDENCIAS', true);
        $sheet->getStyle('A1')->getFont()->setSize(14)->getColor()->setRGB(self::TITLE_COLOR);
        $this->cell($sheet, 1, 2, 'Incidencias por tipo · Del ' . $this->date($header['desde'])
            . ' al ' . $this->date($header['hasta']));
        $this->cell($sheet, 1, 3, 'Facultad: ' . $header['facultad'] . ' · Carrera: ' . $header['carrera']
            . ' · Tipo: ' . $header['tipo'] . ' · Estado: ' . $header['estado']);

        $labels = $oneCareer
            ? ['Nº', 'Fecha y hora', 'Cód. SIS', 'Estudiante', 'Examen', 'Estado']
            : ['Nº', 'Fecha y hora', 'Cód. SIS', 'Estudiante', 'Carrera', 'Examen', 'Estado'];
        $last = count($labels);
        $row = 5;

        foreach ($report['grupos'] as $group) {
            $this->cell($sheet, 1, $row, 'INCIDENCIA: ' . mb_strtoupper($group['tipo']), true);
            $sheet->getStyle('A' . $row)->getFont()->getColor()->setRGB(self::TITLE_COLOR);
            $row++;
            $this->headerRow($sheet, $row++, $labels);

            if ($group['filas'] === []) {
                $this->cell($sheet, 1, $row++, 'Sin registros');
            }

            foreach ($group['filas'] as $index => $incident) {
                $values = [
                    $index + 1,
                    $incident['fecha'],
                    $incident['cod_sis'],
                    mb_strtoupper($incident['estudiante']),
                ];

                if (! $oneCareer) {
                    $values[] = $incident['carrera'] ?? '—';
                }

                $values[] = $incident['examen'];
                $values[] = $incident['estado_etiqueta'];
                $this->valuesRow($sheet, $row++, $values);
            }

            $this->cell($sheet, $last - 1, $row, 'Total ' . mb_strtolower($group['tipo']) . ':', true);
            $this->cell($sheet, $last, $row, count($group['filas']), true);
            $this->border($sheet, $row, $last, Border::BORDER_THIN);
            $row += 2;
        }

        $this->cell($sheet, $last - 1, $row, 'TOTAL GENERAL DE INCIDENCIAS:', true);
        $this->cell($sheet, $last, $row, $report['total'], true);
        $this->border($sheet, $row, $last, Border::BORDER_DOUBLE);

        $this->widths($sheet, $oneCareer ? [6, 18, 13, 40, 34, 16] : [6, 18, 13, 36, 22, 30, 16]);
    }

    /** Una fila por incidencia, con el tipo en una columna: sirve para filtrar y ordenar en Excel. */
    private function detailSheet(Worksheet $sheet, array $report): void
    {
        $sheet->setTitle('Detalle');
        $this->headerRow($sheet, 1, ['Tipo', 'Fecha y hora', 'Cód. SIS', 'Estudiante', 'Carrera', 'Examen', 'Estado']);
        $row = 2;

        foreach ($report['grupos'] as $group) {
            foreach ($group['filas'] as $incident) {
                $this->valuesRow($sheet, $row++, [
                    $group['tipo'],
                    $incident['fecha'],
                    $incident['cod_sis'],
                    mb_strtoupper($incident['estudiante']),
                    $incident['carrera'] ?? '—',
                    $incident['examen'],
                    $incident['estado_etiqueta'],
                ]);
            }
        }

        $sheet->setAutoFilter('A1:G' . max(1, $row - 1));
        $this->widths($sheet, [32, 18, 13, 36, 22, 30, 16]);
    }

    private function headerRow(Worksheet $sheet, int $row, array $labels): void
    {
        foreach ($labels as $index => $label) {
            $this->cell($sheet, $index + 1, $row, mb_strtoupper($label), true);
        }

        $range = 'A' . $row . ':' . Coordinate::stringFromColumnIndex(count($labels)) . $row;
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::HEADER_FILL);
        $sheet->getStyle($range)->getFont()->getColor()->setRGB(self::TITLE_COLOR);
    }

    private function valuesRow(Worksheet $sheet, int $row, array $values): void
    {
        foreach ($values as $index => $value) {
            $this->cell($sheet, $index + 1, $row, $value);
        }
    }

    private function border(Worksheet $sheet, int $row, int $lastColumn, string $style): void
    {
        $range = Coordinate::stringFromColumnIndex($lastColumn - 1) . $row . ':'
            . Coordinate::stringFromColumnIndex($lastColumn) . $row;

        $sheet->getStyle($range)->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);

        if ($style === Border::BORDER_DOUBLE) {
            $sheet->getStyle($range)->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);
        }
    }

    private function cell(
        Worksheet $sheet,
        int $column,
        int $row,
        int|float|string|null $value,
        bool $bold = false
    ): void
    {
        $coordinate = Coordinate::stringFromColumnIndex($column) . $row;

        if (is_int($value) || is_float($value)) {
            $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_NUMERIC);
        } else {
            $sheet->setCellValueExplicit($coordinate, (string) ($value ?? ''), DataType::TYPE_STRING);
        }

        if ($bold) {
            $sheet->getStyle($coordinate)->getFont()->setBold(true);
        }
    }

    private function widths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $index => $width) {
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }
    }

    private function date(string $value): string
    {
        return Carbon::parse($value)->format('d/m/Y');
    }
}
