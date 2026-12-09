<?php

namespace App\Services\Exams;

use App\Support\Reports\ReportBuilder;
use App\Support\Reports\ReportPdf;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Convierte en PDF, con el formato estándar de reportes, los datos que arma FinalReportService (HU-051).
 *
 * Secciones: asistencia por grupo, estudiantes agrupados por grupo, incidencias y estudiantes con beneficio.
 */
class FinalReportPdfService
{
    private const ENTRY_STATES = [
        'A tiempo' => 'ok',
        'Con retraso' => 'alerta',
        'Ausente' => 'neutro',
        'No habilitado' => 'neutro',
        'Sin clasificar' => 'neutro',
    ];

    private const DECISION_STATES = [
        'Aprobada' => 'riesgo',
        'Pendiente de revisión' => 'alerta',
        'Rechazada' => 'neutro',
    ];

    private const ATTENDANCE_NUMBER_WIDTH = 24.0;

    private const STUDENT_COLUMNS = [
        ['titulo' => 'Nº', 'ancho' => 8, 'alinear' => 'cen'],
        ['titulo' => 'Cód. SIS', 'ancho' => 21],
        ['titulo' => 'Estudiante', 'ancho' => 70],
        ['titulo' => 'Aula', 'ancho' => 18],
        ['titulo' => 'Hora ingreso', 'ancho' => 22, 'alinear' => 'cen'],
        ['titulo' => 'Estado', 'ancho' => 41.9],
    ];

    private const INCIDENT_COLUMNS = [
        ['titulo' => 'Nº', 'ancho' => 8, 'alinear' => 'cen'],
        ['titulo' => 'Hora', 'ancho' => 14],
        ['titulo' => 'Estudiante', 'ancho' => 58],
        ['titulo' => 'Tipo de incidencia', 'ancho' => 42],
        ['titulo' => 'Decisión del docente', 'ancho' => 58.9],
    ];

    private const BENEFIT_COLUMNS = [
        ['titulo' => 'Nº', 'ancho' => 8, 'alinear' => 'cen'],
        ['titulo' => 'Hora', 'ancho' => 14],
        ['titulo' => 'Cód. SIS', 'ancho' => 24],
        ['titulo' => 'Estudiante', 'ancho' => 76],
        ['titulo' => 'Registrado por', 'ancho' => 58.9],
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
        $header = $report['cabecera'];

        return $this->pdf->render(
            $this->document($report, $userId),
            'reporte-final-' . Str::slug($header['nombre_examen']) . '-' . $header['fecha'] . '.pdf'
        );
    }

    /** Datos de la vista; las pruebas los usan para revisar el HTML sin generar el PDF. */
    public function document(array $report, ?string $userId): array
    {
        $header = $report['cabecera'];

        return $this->pdf->document([
            'titulo' => 'Reporte final del examen',
            'subtitulo' => $header['nombre_examen'],
            'rango' => null,
            'parametros' => [
                ['Docente' => $header['docente'] ?? '—', 'Materia' => $header['materia'] ?? '—'],
                [
                    'Fecha' => Carbon::parse($header['fecha'])->format('d/m/Y'),
                    'Inicio' => $this->startLabel($header),
                    'Fin' => $header['hora_fin'] ?? '—',
                ],
            ],
        ], $this->body($report), $userId);
    }

    /** «14:00 (apertura 13:50)», como en el boceto; sin apertura registrada solo va la hora programada. */
    private function startLabel(array $header): string
    {
        $start = $header['hora_inicio'] ?? '—';

        return ($header['hora_apertura'] ?? null) === null ? $start : "{$start} (apertura {$header['hora_apertura']})";
    }

    private function body(array $report): ReportBuilder
    {
        $body = new ReportBuilder();

        $this->attendance($body, $report['asistencia']);
        $this->students($body, $report['estudiantes'], $report['asistencia']['grupos']);
        $this->incidents($body, $report['incidencias']);
        $this->benefits($body, $report['beneficios']);

        return $body->end();
    }

    private function attendance(ReportBuilder $body, array $attendance): void
    {
        $totals = $attendance['totales'];

        // Las columnas de no habilitados y sin clasificar solo aparecen si hay alguno, como en la vista web.
        $keys = [
            'inscritos' => 'Inscritos',
            'a_tiempo' => 'A tiempo',
            'con_retraso' => 'Con retraso',
            'ausentes' => 'Ausentes',
        ];

        if ($totals['no_habilitados'] > 0) {
            $keys['no_habilitados'] = 'No habilitados';
        }

        if ($totals['sin_clasificar'] > 0) {
            $keys['sin_clasificar'] = 'Sin clasificar';
        }

        $columns = [[
            'titulo' => 'Grupo',
            'ancho' => round(180.9 - self::ATTENDANCE_NUMBER_WIDTH * count($keys), 1),
        ]];

        foreach ($keys as $label) {
            $columns[] = ['titulo' => $label, 'ancho' => self::ATTENDANCE_NUMBER_WIDTH, 'alinear' => 'der'];
        }

        $body->section('1. Asistencia por grupo')->table($columns);

        foreach ($attendance['grupos'] as $group) {
            $body->row(array_merge(
                ['Grupo ' . $group['num_grupo']],
                array_map(fn (string $key) => (string) $group[$key], array_keys($keys))
            ));
        }

        $body->totalRow(array_merge(
            ['Total general'],
            array_map(fn (string $key) => (string) $totals[$key], array_keys($keys))
        ));
    }

    /**
     * Un grupo por cada grupo del examen, en el mismo orden que la asistencia. La numeración vuelve a 1.
     */
    private function students(ReportBuilder $body, array $students, array $groups): void
    {
        $body->section('2. Estudiantes');

        if ($students === []) {
            $body->emptyNotice('El examen no tiene estudiantes');

            return;
        }

        $byGroup = [];

        foreach ($students as $student) {
            $byGroup[(int) $student['id_grupo']][] = $student;
        }

        $body->table(self::STUDENT_COLUMNS);

        foreach ($groups as $group) {
            $number = (string) $group['num_grupo'];
            $rows = $byGroup[(int) $group['id_grupo']] ?? [];

            if ($rows === []) {
                continue;
            }

            $body->group('Grupo ' . $number);

            foreach ($rows as $index => $student) {
                $body->row([
                    (string) ($index + 1),
                    $student['cod_sis'],
                    mb_strtoupper($student['nombre']) . (($student['es_excepcional'] ?? false) ? ' (Excepcional)' : ''),
                    $student['ambiente'] ?? '—',
                    $student['hora_ingreso'] ?? '—',
                    $this->entryState($student['estado']),
                ], $index === count($rows) - 1 ? 'grupo' : null);
            }

            $body->subtotal('Total grupo ' . $number . ':', count($rows))->gap();
        }
    }

    private function incidents(ReportBuilder $body, array $incidents): void
    {
        $body->section('3. Incidencias');

        if ($incidents === []) {
            $body->emptyNotice('No se registraron incidencias en este examen');

            return;
        }

        $body->table(self::INCIDENT_COLUMNS);

        foreach ($incidents as $index => $incident) {
            $body->row([
                (string) ($index + 1),
                $incident['hora'],
                mb_strtoupper($incident['estudiante'] ?? '—'),
                $incident['tipo'] ?? '—',
                [
                    'texto' => $incident['decision'],
                    'estado' => self::DECISION_STATES[$incident['decision']] ?? 'neutro',
                    'detalle' => $incident['observacion'] ?? null,
                ],
            ], $index === count($incidents) - 1 ? 'grupo' : null);
        }

        $body->subtotal('Total de incidencias:', count($incidents));
    }

    private function benefits(ReportBuilder $body, array $benefits): void
    {
        $body->section('4. Estudiantes con beneficio');

        if ($benefits === []) {
            $body->emptyNotice('No se registraron estudiantes con beneficio en este examen');

            return;
        }

        $body->table(self::BENEFIT_COLUMNS);

        foreach ($benefits as $index => $benefit) {
            $body->row([
                (string) ($index + 1),
                $benefit['hora'],
                $benefit['cod_sis'],
                mb_strtoupper($benefit['estudiante']),
                $benefit['registrado_por'] ?? '—',
            ], $index === count($benefits) - 1 ? 'grupo' : null);
        }

        $body->subtotal('Total de estudiantes con beneficio:', count($benefits));
    }

    /** «Expulsado · 15:10» trae la hora en el mismo texto: la etiqueta va en rojo y la hora como detalle. */
    private function entryState(string $state): array
    {
        if (Str::startsWith($state, 'Expulsado')) {
            return ['texto' => 'Expulsado', 'estado' => 'riesgo', 'detalle' => trim(Str::after($state, '·'))];
        }

        return ['texto' => $state, 'estado' => self::ENTRY_STATES[$state] ?? 'neutro'];
    }
}
