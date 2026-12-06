<?php

namespace Tests\Feature\Reports\Academic;

use App\Models\Role;
use App\Services\Reports\Academic\IncidentsReportPdfService;
use App\Services\Reports\Academic\IncidentsReportService;
use App\Support\Reports\ReportPdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * HU-063: GET /api/reportes/incidencias (y /pdf, /excel), el reporte de incidencias por tipo: reportes de falta
 * con su estado de revisión e intentos de ingreso a exámenes ajenos que nadie reportó.
 */
class IncidentsReportTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRiskCenterRecords;
    use SeedsSecurityAccounts;

    private array $context;
    private int $careerA;
    private int $facultyA;
    private int $copyType;
    private int $impersonationType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSecurityAccounts();

        $this->context = $this->createReportingContext();
        $pair = $this->insertCareerSubjectPair('Ing. de Sistemas', 'Base de Datos I');
        $this->careerA = $pair['id_carrera'];
        $this->facultyA = (int) DB::table('carrera')->where('id_carrera', $this->careerA)->value('id_facultad');

        DB::table('examen')->where('id_examen', $this->context['id_examen'])->update([
            'id_carrera' => $pair['id_carrera'],
            'id_materia' => $pair['id_materia'],
        ]);

        // tipo_falta.nombre es varchar(30) y único: nombre corto con sufijo para no chocar con el catálogo.
        $suffix = substr(uniqid(), -8);
        $this->copyType = $this->insertFaultType("Copia {$suffix}");
        $this->impersonationType = $this->insertFaultType("Suplantación {$suffix}");

        $this->actAs($this->createAccount(Role::ADMINISTRADOR));
    }

    private function url(array $overrides = [], string $suffix = ''): string
    {
        return '/api/reportes/incidencias' . $suffix . '?' . http_build_query(array_merge([
            'desde' => '2026-10-01',
            'hasta' => '2026-10-31',
        ], $overrides));
    }

    private function report(int $type, string $state, ?int $studentId = null, array $extra = []): int
    {
        $overrides = array_merge([
            'id_tipo_falta' => $type,
            'estado' => $state,
            'fecha_reporte' => '2026-10-15 10:00:00+00',
            'id_estudiante' => $studentId ?? $this->context['id_estudiante'],
        ], $extra);

        if ($state !== 'PENDIENTE') {
            $overrides += [
                'fecha_revision' => '2026-10-16 10:00:00+00',
                'id_usuario_revisor' => $this->context['id_usuario'],
            ];
        }

        return $this->insertStudentReport($this->context, $overrides);
    }

    private function attempt(string $reason, int $studentId, string $at = '2026-10-15 10:00:00+00'): int
    {
        return $this->insertEntryAttempt($this->context, [
            'id_estudiante' => $studentId,
            'motivo' => $reason,
            'registrado_en' => $at,
        ]);
    }

    /** Dos reportes revisados, un intento ajeno sin reporte y otro que sí se reportó (cuenta como reporte). */
    private function seedMixed(): void
    {
        $ana = $this->insertStudent('Ana', 'Rojas', null, '202300101');
        $beto = $this->insertStudent('Beto', 'Paz', null, '202300102');
        $caro = $this->insertStudent('Caro', 'Soria', null, '202300103');

        $this->report($this->copyType, 'PENDIENTE', $ana);
        $this->report($this->impersonationType, 'APROBADO', $beto);
        $this->attempt('NO_PERTENECE', $caro);
        $this->attempt('DUPLICADO', $caro);

        $reported = $this->attempt('NO_PERTENECE', $beto);
        $this->report($this->impersonationType, 'PENDIENTE', $beto, [
            'id_intento' => $reported,
            'origen' => 'CONTROL_INGRESO',
        ]);
    }

    public function test_sin_sesion_responde_401_y_un_docente_403(): void
    {
        $this->actAsGuest();
        $this->getJson($this->url())->assertUnauthorized();

        $this->actAs($this->createAccount(Role::DOCENTE));
        $this->getJson($this->url())->assertForbidden();
        $this->get($this->url([], '/pdf'))->assertForbidden();
        $this->get($this->url([], '/excel'))->assertForbidden();
    }

    public function test_sin_incidencias_responde_vacio(): void
    {
        $this->getJson($this->url())->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.total_no_reportadas', 0);
    }

    public function test_reune_reportes_e_intentos_ajenos_no_reportados_sin_contar_dos_veces(): void
    {
        $this->seedMixed();

        $response = $this->getJson($this->url())->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.total_aprobadas', 1)
            ->assertJsonPath('meta.total_pendientes', 2)
            ->assertJsonPath('meta.total_no_reportadas', 1)
            ->assertJsonPath('meta.total_estudiantes', 3);

        // Los intentos no reportados van al final, después de los tipos del catálogo.
        $last = collect($response->json('data'))->last();
        $this->assertSame('INTENTO', $last['origen']);
        $this->assertSame(IncidentsReportService::ALIEN_LABEL, $last['tipo']);
        $this->assertSame('No reportado', $last['estado_etiqueta']);
        $this->assertSame('202300103', $last['cod_sis']);
    }

    public function test_filtra_por_tipo_y_por_estado(): void
    {
        $this->seedMixed();

        $this->getJson($this->url(['tipo' => 'AJENO']))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($this->url(['tipo' => $this->impersonationType]))->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson($this->url(['estado' => 'NO_REPORTADO']))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($this->url(['estado' => 'APROBADO']))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($this->url(['tipo' => 'AJENO', 'estado' => 'APROBADO']))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_filtra_por_facultad_y_carrera_del_examen(): void
    {
        $this->seedMixed();

        $this->getJson($this->url(['facultad' => $this->facultyA]))->assertOk()->assertJsonPath('meta.total', 4);
        $this->getJson($this->url(['facultad' => $this->facultyA, 'carrera' => $this->careerA]))
            ->assertOk()
            ->assertJsonPath('meta.total', 4);

        $other = $this->insertCareerSubjectPair('Economía', 'Microeconomía');
        $otherFaculty = (int) DB::table('carrera')->where('id_carrera', $other['id_carrera'])->value('id_facultad');

        $this->getJson($this->url(['facultad' => $otherFaculty]))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->url(['carrera' => $other['id_carrera']]))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_interpreta_el_rango_en_hora_de_la_paz(): void
    {
        $student = $this->insertStudent('Rango', 'La Paz', null, '202300777');

        // 23:59:59 La Paz del 14/10 (fuera), 00:00 La Paz del 15/10 (dentro), 00:00 La Paz del 16/10 (fuera).
        $this->attempt('NO_PERTENECE', $student, '2026-10-15 03:59:59+00');
        $this->attempt('NO_PERTENECE', $student, '2026-10-15 04:00:00+00');
        $this->attempt('NO_PERTENECE', $student, '2026-10-16 04:00:00+00');

        $this->getJson($this->url(['desde' => '2026-10-15', 'hasta' => '2026-10-15']))
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_valida_las_fechas_el_tipo_y_el_estado(): void
    {
        $this->getJson($this->url(['desde' => '2026-10-31', 'hasta' => '2026-10-01']))
            ->assertStatus(422)
            ->assertJsonPath('errors.hasta.0', 'La fecha de inicio debe ser anterior a la fecha de fin.');

        $this->getJson('/api/reportes/incidencias')->assertStatus(422)->assertJsonValidationErrors(['desde', 'hasta']);
        $this->getJson($this->url(['tipo' => 'OTRO']))->assertStatus(422)->assertJsonValidationErrors('tipo');
        $this->getJson($this->url(['estado' => 'VENCIDO']))->assertStatus(422)->assertJsonValidationErrors('estado');
    }

    public function test_el_reporte_agrupa_por_tipo_y_muestra_los_tipos_sin_registros(): void
    {
        $this->seedMixed();

        $report = app(IncidentsReportService::class)->export(['desde' => '2026-10-01', 'hasta' => '2026-10-31']);
        $groups = collect($report['grupos'])->keyBy('clave');

        $this->assertSame(4, $report['total']);
        $this->assertSame(IncidentsReportService::ALIEN_TYPE, collect($report['grupos'])->last()['clave']);
        $this->assertCount(1, $groups[(string) $this->copyType]['filas']);
        $this->assertCount(2, $groups[(string) $this->impersonationType]['filas']);
        $this->assertCount(1, $groups[IncidentsReportService::ALIEN_TYPE]['filas']);
        $this->assertSame([], $groups[(string) $this->context['id_tipo_falta']]['filas']);
    }

    public function test_el_resumen_por_carrera_no_junta_carreras_del_mismo_nombre_de_distintas_facultades(): void
    {
        $other = $this->insertCareerSubjectPair('Ing. de Sistemas', 'Redes I');
        $second = $this->createReportingContext();
        DB::table('examen')->where('id_examen', $second['id_examen'])->update([
            'id_carrera' => $other['id_carrera'],
            'id_materia' => $other['id_materia'],
        ]);

        $this->report($this->copyType, 'PENDIENTE');
        $this->insertStudentReport($second, [
            'id_tipo_falta' => $this->copyType,
            'estado' => 'PENDIENTE',
            'fecha_reporte' => '2026-10-15 10:00:00+00',
            'id_estudiante' => $second['id_estudiante'],
        ]);

        $report = app(IncidentsReportService::class)->export(['desde' => '2026-10-01', 'hasta' => '2026-10-31']);
        $rows = collect($report['grupos'])->flatMap(fn (array $group) => $group['filas']);

        $this->assertEqualsCanonicalizing(
            [$this->careerA, $other['id_carrera']],
            $rows->pluck('id_carrera')->all()
        );

        $facultyA = DB::table('facultad')->where('id_facultad', $this->facultyA)->value('nombre');
        $facultyB = DB::table('carrera')->join('facultad', 'facultad.id_facultad', '=', 'carrera.id_facultad')
            ->where('carrera.id_carrera', $other['id_carrera'])->value('facultad.nombre');

        $html = app(ReportPdf::class)->html(app(IncidentsReportPdfService::class)->document(
            $report,
            $this->administratorId
        ));

        $this->assertStringContainsString('Ing. de Sistemas (' . $facultyA . ')', $html);
        $this->assertStringContainsString('Ing. de Sistemas (' . $facultyB . ')', $html);
    }

    public function test_el_pdf_sigue_el_formato_estandar(): void
    {
        $this->seedMixed();
        $filters = ['desde' => '2026-10-01', 'hasta' => '2026-10-31'];

        $html = $this->pdfHtml($filters);

        $this->assertStringContainsString('Reporte de incidencias', $html);
        $this->assertStringContainsString('Incidencia: ' . IncidentsReportService::ALIEN_LABEL, $html);
        $this->assertStringContainsString('Sin registros', $html);
        $this->assertStringContainsString('TOTAL GENERAL DE INCIDENCIAS:', $html);
        $this->assertStringContainsString('Resumen por carrera', $html);
        $this->assertStringContainsString('*** FIN DEL REPORTE ***', $html);

        $oneCareer = $this->pdfHtml($filters + ['facultad' => $this->facultyA, 'carrera' => $this->careerA]);

        $this->assertStringContainsString('Resumen por tipo y estado', $oneCareer);
        $this->assertStringNotContainsString('Resumen por carrera', $oneCareer);
    }

    public function test_muchas_incidencias_se_reparten_en_varias_hojas_con_continuacion(): void
    {
        for ($i = 1; $i <= 45; $i++) {
            $this->attempt('NO_PERTENECE', $this->insertStudent('Est', 'Num ' . $i, null, (string) (202310000 + $i)));
        }

        $html = $this->pdfHtml(['desde' => '2026-10-01', 'hasta' => '2026-10-31', 'tipo' => 'AJENO']);

        $this->assertStringContainsString('(continuación)', $html);
        $this->assertStringContainsString('Continúa en la página siguiente…', $html);
        $this->assertSame(1, preg_match('/>1 de (\d+)</', $html, $pages));
        $this->assertGreaterThan(1, (int) $pages[1]);
    }

    public function test_descarga_el_pdf_y_el_excel(): void
    {
        $this->seedMixed();

        $pdf = $this->get($this->url([], '/pdf'))->assertOk();
        $pdf->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString(
            'reporte-incidencias-20261001-20261031.pdf',
            $pdf->headers->get('Content-Disposition')
        );

        $excel = $this->get($this->url([], '/excel'))->assertOk();
        $this->assertStringContainsString(
            'reporte-incidencias-20261001-20261031.xlsx',
            $excel->headers->get('Content-Disposition')
        );

        $path = tempnam(sys_get_temp_dir(), 'hu063');

        try {
            file_put_contents($path, $excel->getContent());
            $book = IOFactory::createReader('Xlsx')->load($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame(['Incidencias', 'Detalle'], $book->getSheetNames());
        $this->assertSame('REPORTE DE INCIDENCIAS', $book->getSheetByName('Incidencias')->getCell('A1')->getValue());
        // Encabezado + 4 incidencias en el detalle plano.
        $this->assertSame(5, $book->getSheetByName('Detalle')->getHighestDataRow());
    }

    private function pdfHtml(array $filters): string
    {
        $report = app(IncidentsReportService::class)->export($filters);
        $document = app(IncidentsReportPdfService::class)->document($report, $this->administratorId);

        return app(ReportPdf::class)->html($document);
    }
}
