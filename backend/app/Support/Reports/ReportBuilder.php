<?php

namespace App\Support\Reports;

/**
 * Arma, en orden, las líneas del cuerpo de un reporte con formato estándar. ReportLayout las reparte en hojas.
 *
 * Una columna es ['titulo' => 'Cód. SIS', 'ancho' => 19 (mm), 'alinear' => 'izq'|'der'|'cen', 'max' => opcional].
 * Una celda es un texto o ['texto' => 'Aprobada', 'estado' => 'ok'|'alerta'|'riesgo'|'neutro', 'detalle' => '…'].
 * Los anchos de una tabla deben sumar ReportLayout::CONTENT_WIDTH.
 */
final class ReportBuilder
{
    /** Altura del gráfico de barras: título, leyenda y relleno, más una fila por barra. */
    private const CHART_BASE = 18.0;
    private const CHART_ROW = 6.0;

    /** @var array<int, array<string, mixed>> */
    private array $lines = [];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $columns = null;

    public function section(string $title): self
    {
        $this->context(null, null);
        $this->lines[] = ['tipo' => 'seccion', 'texto' => $title];

        return $this;
    }

    /** Abre una tabla y escribe su encabezado de columnas; se repite en cada hoja mientras la tabla siga. */
    public function table(array $columns): self
    {
        $this->columns = $columns;
        $this->context($columns, null);
        $this->lines[] = ['tipo' => 'encabezado', 'columnas' => $columns];

        return $this;
    }

    public function group(string $title, ?string $note = null): self
    {
        $this->lines[] = ['tipo' => 'grupo', 'texto' => $title, 'nota' => $note];
        $this->context($this->columns, $title);

        return $this;
    }

    /**
     * @param string|null $closes 'grupo' si es la última fila de un grupo, 'reporte' si además le sigue el total
     *                            general; así la fila no se separa de sus totales.
     */
    public function row(array $cells, ?string $closes = null): self
    {
        $this->lines[] = ['tipo' => 'fila', 'columnas' => $this->columns, 'celdas' => $cells, 'cierra' => $closes];

        return $this;
    }

    /** Fila de totales de una tabla de resumen, con doble subrayado. Cierra la tabla. */
    public function totalRow(array $cells): self
    {
        $this->lines[] = ['tipo' => 'total_fila', 'columnas' => $this->columns, 'celdas' => $cells];
        $this->context(null, null);

        return $this;
    }

    /** Total del grupo: cierra el grupo, la tabla sigue. */
    public function subtotal(string $label, $value): self
    {
        $this->lines[] = ['tipo' => 'subtotal', 'texto' => $label, 'valor' => (string) $value];
        $this->context($this->columns, null);

        return $this;
    }

    public function emptyNotice(string $text): self
    {
        $this->lines[] = ['tipo' => 'vacio', 'texto' => $text];

        return $this;
    }

    public function gap(): self
    {
        $this->lines[] = ['tipo' => 'espacio'];

        return $this;
    }

    /** Total general con doble subrayado. Cierra la tabla. */
    public function total(string $label, $value): self
    {
        $this->context(null, null);
        $this->lines[] = ['tipo' => 'total', 'texto' => $label, 'valor' => (string) $value];

        return $this;
    }

    /**
     * Gráfico de barras horizontales apiladas.
     *
     * @param array<int, array{nombre: string, color: string}> $series
     * @param array<int, array{etiqueta: string, valores: array<int, int>}> $bars
     */
    public function chart(string $title, array $series, array $bars): self
    {
        $this->context(null, null);
        $this->lines[] = [
            'tipo' => 'barras',
            'texto' => $title,
            'series' => $series,
            'barras' => $bars,
            'alto' => self::CHART_BASE + self::CHART_ROW * count($bars),
        ];

        return $this;
    }

    /** El resumen y los gráficos empiezan en una hoja nueva. */
    public function pageBreak(): self
    {
        $this->context(null, null);
        $this->lines[] = ['tipo' => 'salto'];

        return $this;
    }

    public function end(): self
    {
        $this->context(null, null);
        $this->lines[] = ['tipo' => 'fin'];

        return $this;
    }

    /** @return array<int, array<string, mixed>> */
    public function lines(): array
    {
        return $this->lines;
    }

    private function context(?array $columns, ?string $group): void
    {
        if ($columns === null) {
            $this->columns = null;
        }

        $this->lines[] = ['tipo' => 'contexto', 'columnas' => $columns, 'grupo' => $group];
    }
}
