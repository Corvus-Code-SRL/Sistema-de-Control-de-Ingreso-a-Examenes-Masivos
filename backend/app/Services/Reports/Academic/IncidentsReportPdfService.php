<?php

namespace App\Services\Reports\Academic;

use App\Support\Reports\ReportBuilder;
use App\Support\Reports\ReportLayout;
use App\Support\Reports\ReportPdf;
use Illuminate\Support\Carbon;

/**
 * HU-063: reporte de incidencias en PDF con el formato estándar de reportes.
 *
 * Cada tipo de incidencia es un grupo con sus filas y su total; después sigue el siguiente tipo. Al final, en hoja
 * nueva, el resumen: por carrera si se pidieron todas las carreras, o por tipo y estado si se eligió una.
 */
class IncidentsReportPdfService
{
    public const STATE_TAGS = [
        'APROBADO' => 'riesgo',
        'PENDIENTE' => 'alerta',
        'RECHAZADO' => 'neutro',
        IncidentsReportService::NOT_REPORTED => 'neutro',
    ];

    private const CHART_MAX_BARS = 15;

    private const TYPE_COLORS = ['#005E68', '#FFCB32', '#7FB8BE', '#A7B0B4', '#05383E', '#2E7F82', '#E8B720'];

    private const STATE_COLORS = [
        'APROBADO' => '#D92D20',
        'PENDIENTE' => '#FFCB32',
        'RECHAZADO' => '#A7B0B4',
        IncidentsReportService::NOT_REPORTED => '#D8ECEE',
    ];

    private const ALL_CAREERS_COLUMNS = [
        ['titulo' => 'Nº', 'ancho' => 7, 'alinear' => 'cen'],
        ['titulo' => 'Fecha y hora', 'ancho' => 28],
        ['titulo' => 'Cód. SIS', 'ancho' => 19],
        ['titulo' => 'Estudiante', 'ancho' => 49],
        ['titulo' => 'Carrera', 'ancho' => 26],
        ['titulo' => 'Examen', 'ancho' => 29],
        ['titulo' => 'Estado', 'ancho' => 22.9],
    ];

    /** Con una sola carrera la columna Carrera sobra: va en los parámetros. */
    private const ONE_CAREER_COLUMNS = [
        ['titulo' => 'Nº', 'ancho' => 7, 'alinear' => 'cen'],
        ['titulo' => 'Fecha y hora', 'ancho' => 28],
        ['titulo' => 'Cód. SIS', 'ancho' => 19],
        ['titulo' => 'Estudiante', 'ancho' => 62],
        ['titulo' => 'Examen', 'ancho' => 44],
        ['titulo' => 'Estado', 'ancho' => 20.9],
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
        return $this->pdf->render($this->document($report, $userId), $this->fileName($report['cabecera'], 'pdf'));
    }

    /** Datos de la vista; las pruebas los usan para revisar el HTML sin generar el PDF. */
    public function document(array $report, ?string $userId): array
    {
        $header = $report['cabecera'];

        return $this->pdf->document([
            'titulo' => 'Reporte de incidencias',
            'subtitulo' => 'Incidencias por tipo',
            'rango' => 'Del ' . $this->date($header['desde']) . ' al ' . $this->date($header['hasta']),
            'parametros' => [
                ['Facultad' => $header['facultad']],
                ['Carrera' => $header['carrera'], 'Tipo' => $header['tipo'], 'Estado' => $header['estado']],
            ],
        ], $this->body($report), $userId);
    }

    public function fileName(array $header, string $extension): string
    {
        return 'reporte-incidencias-'
            . str_replace('-', '', $header['desde'])
            . '-'
            . str_replace('-', '', $header['hasta'])
            . '.' . $extension;
    }

    private function body(array $report): ReportBuilder
    {
        $oneCareer = $report['cabecera']['una_carrera'];
        $groups = $report['grupos'];
        $body = (new ReportBuilder())->table($oneCareer ? self::ONE_CAREER_COLUMNS : self::ALL_CAREERS_COLUMNS);
        $lastGroup = count($groups) - 1;

        foreach ($groups as $position => $group) {
            $body->group('Incidencia: ' . $group['tipo']);
            $rows = $group['filas'];

            if ($rows === []) {
                $body->emptyNotice('Sin registros');
            }

            foreach ($rows as $index => $row) {
                $closes = $index === count($rows) - 1 ? ($position === $lastGroup ? 'reporte' : 'grupo') : null;
                $body->row($this->cells($index + 1, $row, $oneCareer), $closes);
            }

            $body->subtotal('Total ' . mb_strtolower($group['tipo']) . ':', count($rows))->gap();
        }

        $body->total('TOTAL GENERAL DE INCIDENCIAS:', $report['total']);

        if ($report['total'] > 0) {
            $body->pageBreak();
            $oneCareer ? $this->summaryByState($body, $report) : $this->summaryByCareer($body, $report);
        }

        return $body->end();
    }

    private function cells(int $number, array $row, bool $oneCareer): array
    {
        $cells = [
            (string) $number,
            $row['fecha'],
            $row['cod_sis'],
            mb_strtoupper($row['estudiante']),
        ];

        if (! $oneCareer) {
            $cells[] = $row['carrera'] ?? '—';
        }

        $cells[] = $row['examen'];
        $cells[] = ['texto' => $row['estado_etiqueta'], 'estado' => self::STATE_TAGS[$row['estado']] ?? 'neutro'];

        return $cells;
    }

    /**
     * Carreras (filas) por tipo (columnas), de la que más incidencias tiene a la que menos. Se agrupa por id_carrera:
     * dos carreras con el mismo nombre en facultades distintas son filas distintas y llevan su facultad al lado.
     */
    private function summaryByCareer(ReportBuilder $body, array $report): void
    {
        $groups = $report['grupos'];
        $total = $report['total'];
        $matrix = [];
        $careers = [];

        foreach ($groups as $column => $group) {
            foreach ($group['filas'] as $row) {
                $id = $row['id_carrera'] ?? 0;
                $careers[$id] = $careers[$id] ?? [
                    'nombre' => $row['carrera'] ?? 'Sin carrera',
                    'facultad' => $row['facultad'] ?? null,
                ];
                $matrix[$id] = $matrix[$id] ?? array_fill(0, count($groups), 0);
                $matrix[$id][$column]++;
            }
        }

        $labels = $this->careerLabels($careers);

        uksort($matrix, fn ($a, $b) => [array_sum($matrix[$b]), $labels[$a], $a]
            <=> [array_sum($matrix[$a]), $labels[$b], $b]);

        // Con nombres repetidos la columna Carrera necesita lugar para la facultad: se le quita a las de tipo.
        $typesBlock = count(array_unique(array_column($careers, 'nombre'))) < count($careers) ? 70 : 100;
        $typeWidth = round($typesBlock / max(1, count($groups)), 2);
        $columns = [[
            'titulo' => 'Carrera',
            'ancho' => round(ReportLayout::CONTENT_WIDTH - 40 - $typeWidth * count($groups), 2),
        ]];

        foreach ($groups as $group) {
            $columns[] = ['titulo' => $this->shortName($group), 'ancho' => $typeWidth, 'alinear' => 'der'];
        }

        $columns[] = ['titulo' => 'Total', 'ancho' => 20, 'alinear' => 'der'];
        $columns[] = ['titulo' => '%', 'ancho' => 20, 'alinear' => 'der'];

        $body->section('Resumen por carrera — Facultad: ' . $report['cabecera']['facultad'])->table($columns);

        foreach ($matrix as $id => $values) {
            $body->row(array_merge(
                [$labels[$id]],
                array_map('strval', $values),
                [(string) array_sum($values), $this->percent(array_sum($values), $total)]
            ));
        }

        $body->totalRow(array_merge(
            ['Total general'],
            array_map(fn (array $group) => (string) count($group['filas']), $groups),
            [(string) $total, '100%']
        ));

        // El gráfico muestra las carreras con más incidencias para que siempre entre en una hoja.
        $topIds = array_slice(array_keys($matrix), 0, self::CHART_MAX_BARS);

        $body->chart(
            count($matrix) > self::CHART_MAX_BARS
                ? 'Incidencias por carrera (las ' . self::CHART_MAX_BARS . ' con más incidencias)'
                : 'Incidencias por carrera',
            $this->typeSeries($groups),
            array_map(fn ($id) => ['etiqueta' => $labels[$id], 'valores' => $matrix[$id]], $topIds)
        );
    }

    /**
     * Nombre de cada carrera para el resumen; si el nombre se repite entre carreras, lleva su facultad.
     *
     * @param array<int, array{nombre: string, facultad: string|null}> $careers por id_carrera
     * @return array<int, string>
     */
    private function careerLabels(array $careers): array
    {
        $repeated = array_count_values(array_column($careers, 'nombre'));
        $labels = [];

        foreach ($careers as $id => $career) {
            $labels[$id] = $repeated[$career['nombre']] > 1 && $career['facultad'] !== null
                ? $career['nombre'] . ' (' . $career['facultad'] . ')'
                : $career['nombre'];
        }

        return $labels;
    }

    /** Con una carrera: tipos (filas) por estado (columnas). */
    private function summaryByState(ReportBuilder $body, array $report): void
    {
        $states = array_keys(IncidentsReportService::STATE_LABELS);
        $total = $report['total'];

        $columns = [['titulo' => 'Tipo de incidencia', 'ancho' => 60.9]];

        foreach ($states as $state) {
            $columns[] = ['titulo' => IncidentsReportService::STATE_LABELS[$state], 'ancho' => 20, 'alinear' => 'der'];
        }

        $columns[] = ['titulo' => 'Total', 'ancho' => 20, 'alinear' => 'der'];
        $columns[] = ['titulo' => '%', 'ancho' => 20, 'alinear' => 'der'];

        $body->section('Resumen por tipo y estado — Carrera: ' . $report['cabecera']['carrera'])->table($columns);

        $bars = [];
        $byState = array_fill(0, count($states), 0);

        foreach ($report['grupos'] as $group) {
            $values = array_map(fn (string $state) => $this->countState($group['filas'], $state), $states);

            foreach ($values as $index => $value) {
                $byState[$index] += $value;
            }

            $bars[] = ['etiqueta' => $group['tipo'], 'valores' => $values];
            $body->row(array_merge(
                [$group['tipo']],
                array_map('strval', $values),
                [(string) count($group['filas']), $this->percent(count($group['filas']), $total)]
            ));
        }

        $body->totalRow(array_merge(['Total general'], array_map('strval', $byState), [(string) $total, '100%']));

        $body->chart(
            'Incidencias por tipo',
            array_map(fn (string $state) => [
                'nombre' => IncidentsReportService::STATE_LABELS[$state],
                'color' => self::STATE_COLORS[$state],
            ], $states),
            $bars
        );
    }

    private function countState(array $rows, string $state): int
    {
        return count(array_filter($rows, fn (array $row) => $row['estado'] === $state));
    }

    /** @return array<int, array{nombre: string, color: string}> */
    private function typeSeries(array $groups): array
    {
        return array_map(fn (array $group, int $index) => [
            'nombre' => $group['tipo'],
            'color' => self::TYPE_COLORS[$index % count(self::TYPE_COLORS)],
        ], $groups, array_keys($groups));
    }

    /** Encabezado corto de columna: la primera palabra del tipo; el intento ajeno, «Ex. ajeno». */
    private function shortName(array $group): string
    {
        if ($group['clave'] === IncidentsReportService::ALIEN_TYPE) {
            return 'Ex. ajeno';
        }

        return mb_substr(explode(' ', $group['tipo'])[0], 0, 12);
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
