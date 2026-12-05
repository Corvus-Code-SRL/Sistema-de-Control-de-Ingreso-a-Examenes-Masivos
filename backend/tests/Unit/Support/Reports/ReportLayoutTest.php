<?php

namespace Tests\Unit\Support\Reports;

use App\Support\Reports\ReportBuilder;
use App\Support\Reports\ReportLayout;
use PHPUnit\Framework\TestCase;

/**
 * Reglas de varias páginas del formato estándar de reportes (docs/reports/formato-estandar.md).
 */
class ReportLayoutTest extends TestCase
{
    private const COLUMNS = [
        ['titulo' => 'Nº', 'ancho' => 8, 'alinear' => 'cen'],
        ['titulo' => 'Estudiante', 'ancho' => 172.9],
    ];

    /** Un grupo de $rows filas; con $closesReport la última fila cierra también el reporte. */
    private function report(int $rows, bool $closesReport = true): ReportBuilder
    {
        $body = (new ReportBuilder())->table(self::COLUMNS)->group('Incidencia: copia en examen');

        for ($i = 1; $i <= $rows; $i++) {
            $closes = $i === $rows ? ($closesReport ? 'reporte' : 'grupo') : null;
            $body->row([(string) $i, 'ESTUDIANTE ' . $i], $closes);
        }

        return $body->subtotal('Total copia en examen:', $rows)->gap()->total('TOTAL GENERAL:', $rows)->end();
    }

    /** @return array<int, string> tipos de segmento de una hoja */
    private function types(array $page): array
    {
        return array_column($page, 'tipo');
    }

    private function rowsOf(array $page): int
    {
        return array_sum(array_map(
            fn (array $segment) => $segment['tipo'] === 'tabla' ? count($segment['filas']) : 0,
            $page
        ));
    }

    public function test_un_reporte_corto_entra_en_una_hoja(): void
    {
        $pages = ReportLayout::paginate($this->report(5)->lines(), 1);

        $this->assertCount(1, $pages);
        $this->assertSame(5, $this->rowsOf($pages[0]));
        $this->assertContains('fin', $this->types($pages[0]));
        $this->assertNotContains('continua', $this->types($pages[0]));
    }

    public function test_un_grupo_cortado_repite_encabezado_y_titulo_con_continuacion(): void
    {
        $pages = ReportLayout::paginate($this->report(40)->lines(), 1);

        $this->assertCount(2, $pages);
        $this->assertSame('continua', end($pages[0])['tipo']);

        $second = $pages[1];
        $this->assertSame('tabla', $second[0]['tipo']);
        $this->assertTrue($second[0]['encabezado']);
        $this->assertSame('grupo', $second[1]['tipo']);
        $this->assertTrue($second[1]['continuacion']);
        $this->assertSame(40, $this->rowsOf($pages[0]) + $this->rowsOf($second));
    }

    public function test_el_total_general_nunca_queda_solo_en_una_hoja(): void
    {
        // 29 filas: la última no entra junto con su total y el total general, así que pasan juntas.
        $pages = ReportLayout::paginate($this->report(29)->lines(), 1);

        $this->assertCount(2, $pages);
        $this->assertSame(28, $this->rowsOf($pages[0]));
        $this->assertSame(1, $this->rowsOf($pages[1]));
        $this->assertContains('subtotal', $this->types($pages[1]));
        $this->assertContains('total', $this->types($pages[1]));
        $this->assertNotContains('total', $this->types($pages[0]));
    }

    public function test_la_ultima_fila_de_un_grupo_no_se_separa_de_su_total(): void
    {
        $pages = ReportLayout::paginate($this->report(30, false)->lines(), 1);

        foreach ($pages as $page) {
            $types = $this->types($page);
            $subtotal = array_search('subtotal', $types, true);

            if ($subtotal !== false) {
                $this->assertGreaterThan(0, $subtotal);
                $this->assertSame('tabla', $types[$subtotal - 1]);
            }
        }
    }

    public function test_un_salto_empieza_hoja_nueva(): void
    {
        $body = $this->report(3);
        $body->pageBreak()->section('Resumen')->table(self::COLUMNS)->row(['1', 'X'])->totalRow(['', 'Total']);

        $pages = ReportLayout::paginate($body->lines(), 1);

        $this->assertCount(2, $pages);
        $this->assertSame('seccion', $pages[1][0]['tipo']);
    }

    public function test_recorta_el_texto_que_no_entra_en_la_columna(): void
    {
        $segments = ReportLayout::segments([[
            'tipo' => 'fila',
            'columnas' => [['titulo' => 'Estudiante', 'ancho' => 20]],
            'celdas' => ['RODRIGO GUTIÉRREZ TERRAZAS'],
        ]]);

        $text = $segments[0]['filas'][0]['celdas'][0]['texto'];

        $this->assertStringEndsWith('…', $text);
        $this->assertLessThan(mb_strlen('RODRIGO GUTIÉRREZ TERRAZAS'), mb_strlen($text));
    }
}
