<?php

namespace App\Support\Reports;

/**
 * Formato estándar de los reportes de salida (docs/reports/formato-estandar.md).
 *
 * Reparte las líneas de un reporte en hojas carta con alturas fijas y aplica las reglas de varias páginas:
 * encabezado de columnas y título de grupo repetidos con «(continuación)», la última fila de un grupo junto a su
 * total, el total general nunca solo en una hoja y un título nunca huérfano al pie.
 */
final class ReportLayout
{
    public const PAPER = 'letter';

    /** Medidas del estándar en milímetros: hoja carta vertical, márgenes 2 cm izquierdo y 1,5 cm el resto. */
    public const PAGE_HEIGHT = 279.4;
    public const MARGIN_TOP = 15.0;
    public const MARGIN_BOTTOM = 15.0;
    public const CONTENT_WIDTH = 180.9;

    private const HEADER = 20.0;
    private const PARAMETER_ROW = 7.0;
    private const FOOTER = 8.0;
    private const BODY_PADDING = 3.0;

    /** Holgura para que una diferencia de redondeo de dompdf nunca empuje una línea a otra hoja. */
    private const SAFETY = 6.0;

    /** Altura de cada línea. Debe coincidir con resources/views/reports/standard.blade.php. */
    public const HEIGHTS = [
        'encabezado' => 8.0,
        'fila' => 6.0,
        'total_fila' => 8.0,
        'grupo' => 8.0,
        'subtotal' => 7.0,
        'espacio' => 5.0,
        'total' => 8.0,
        'seccion' => 9.0,
        'vacio' => 12.0,
        'fin' => 10.0,
        'continua' => 5.0,
    ];

    /**
     * Ancho aproximado (mm) de los caracteres de Helvetica 7,6 pt, para recortar sin que la fila se parta en dos
     * líneas. Relleno de la celda: 2 × 1,1 mm; la etiqueta de estado suma su propio relleno.
     */
    private const WIDTH_UPPER = 1.82;
    private const WIDTH_LOWER = 1.36;
    private const WIDTH_DIGIT = 1.49;
    private const WIDTH_SPACE = 0.75;
    private const WIDTH_OTHER = 0.95;
    private const CELL_PADDING = 2.4;
    private const TAG_PADDING = 3.2;

    public static function bodyHeight(int $parameterRows): float
    {
        return self::PAGE_HEIGHT - self::MARGIN_TOP - self::MARGIN_BOTTOM - self::HEADER
            - self::PARAMETER_ROW * $parameterRows - self::FOOTER - self::BODY_PADDING;
    }

    /**
     * @param array<int, array<string, mixed>> $lines líneas armadas con ReportBuilder
     * @return array<int, array<int, array<string, mixed>>> hojas con sus segmentos listos para la vista
     */
    public static function paginate(array $lines, int $parameterRows): array
    {
        $capacity = self::bodyHeight($parameterRows) - self::SAFETY;
        $pages = [];
        $current = [];
        $used = 0.0;
        $context = null;

        foreach ($lines as $line) {
            $type = $line['tipo'];

            if ($type === 'contexto') {
                $context = $line;

                continue;
            }

            if ($type === 'salto') {
                if ($current !== []) {
                    $pages[] = $current;
                    $current = [];
                    $used = 0.0;
                }

                continue;
            }

            $height = self::heightOf($line);
            $limit = $type === 'fin' ? $capacity + self::SAFETY - self::HEIGHTS['continua'] : $capacity;

            if ($current !== [] && $used + self::keepHeight($line, $height) > $limit) {
                $current[] = ['tipo' => 'continua'];
                $pages[] = $current;
                $current = [];
                $used = 0.0;

                // Si la línea que no entró ya es un encabezado o una sección, no se repite el de antes.
                if ($context !== null && ! in_array($type, ['encabezado', 'seccion'], true)) {
                    if ($context['columnas'] !== null) {
                        $current[] = ['tipo' => 'encabezado', 'columnas' => $context['columnas']];
                        $used += self::HEIGHTS['encabezado'];
                    }

                    if ($context['grupo'] !== null) {
                        $current[] = ['tipo' => 'grupo', 'texto' => $context['grupo'], 'continuacion' => true];
                        $used += self::HEIGHTS['grupo'];
                    }
                }
            }

            $current[] = $line;
            $used += $height;
        }

        $pages[] = $current;

        return array_map([self::class, 'segments'], $pages);
    }

    private static function heightOf(array $line): float
    {
        return (float) ($line['alto'] ?? self::HEIGHTS[$line['tipo']]);
    }

    /** Lo que tiene que entrar en la hoja para escribir la línea sin dejar nada huérfano. */
    private static function keepHeight(array $line, float $height): float
    {
        $type = $line['tipo'];
        $row = self::HEIGHTS['fila'];

        if (in_array($type, ['grupo', 'encabezado'], true)) {
            return $height + 2 * $row;
        }

        if ($type === 'seccion') {
            return $height + self::HEIGHTS['encabezado'] + 2 * $row;
        }

        if ($type === 'vacio') {
            return $height + self::HEIGHTS['subtotal'];
        }

        if ($type === 'fila' && ($line['cierra'] ?? null) === 'grupo') {
            return $height + self::HEIGHTS['subtotal'];
        }

        if ($type === 'fila' && ($line['cierra'] ?? null) === 'reporte') {
            return $height + self::HEIGHTS['subtotal'] + self::HEIGHTS['espacio'] + self::HEIGHTS['total'];
        }

        return $height;
    }

    /**
     * Une las filas seguidas de una misma tabla en un segmento y recorta cada celda a su columna.
     *
     * @param array<int, array<string, mixed>> $lines
     * @return array<int, array<string, mixed>>
     */
    public static function segments(array $lines): array
    {
        $segments = [];
        $table = null;

        foreach ($lines as $line) {
            $type = $line['tipo'];

            if (in_array($type, ['encabezado', 'fila', 'total_fila'], true)) {
                if ($table !== null && ($type === 'encabezado' || $table['columnas'] !== $line['columnas'])) {
                    $segments[] = $table;
                    $table = null;
                }

                if ($table === null) {
                    $table = ['tipo' => 'tabla', 'columnas' => $line['columnas'], 'encabezado' => false, 'filas' => []];
                }

                if ($type === 'encabezado') {
                    $table['encabezado'] = true;

                    continue;
                }

                $table['filas'][] = [
                    'total' => $type === 'total_fila',
                    'celdas' => self::cells($line['columnas'], $line['celdas']),
                ];

                continue;
            }

            if ($table !== null) {
                $segments[] = $table;
                $table = null;
            }

            $segments[] = $line;
        }

        if ($table !== null) {
            $segments[] = $table;
        }

        return $segments;
    }

    /**
     * @param array<int, array<string, mixed>> $columns
     * @param array<int, mixed> $cells
     * @return array<int, array{texto: string, estado: string|null, detalle: string|null}>
     */
    private static function cells(array $columns, array $cells): array
    {
        $result = [];

        foreach ($columns as $index => $column) {
            $cell = $cells[$index] ?? '';
            $cell = is_array($cell) ? $cell : ['texto' => $cell];
            $state = $cell['estado'] ?? null;
            $room = (float) $column['ancho'] - self::CELL_PADDING - ($state !== null ? self::TAG_PADDING : 0.0);

            $text = self::cut((string) ($cell['texto'] ?? ''), $room);
            $detail = isset($cell['detalle']) && $cell['detalle'] !== ''
                ? self::cut(' · ' . $cell['detalle'], $room - self::widthOf($text) - ($state !== null ? 1.0 : 0.0))
                : '';

            $result[] = [
                'texto' => $text,
                'estado' => $state,
                'detalle' => mb_strlen($detail) < 5 ? null : ltrim(mb_substr($detail, 3)),
            ];
        }

        return $result;
    }

    /** Recorta el texto con «…» para que entre en $room milímetros. */
    private static function cut(string $text, float $room): string
    {
        if (self::widthOf($text) <= $room) {
            return $text;
        }

        $result = '';
        $used = self::WIDTH_OTHER;

        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            $used += self::charWidth($char);

            if ($used > $room) {
                break;
            }

            $result .= $char;
        }

        return $result === '' ? '' : rtrim($result) . '…';
    }

    private static function widthOf(string $text): float
    {
        $width = 0.0;

        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            $width += self::charWidth($char);
        }

        return $width;
    }

    private static function charWidth(string $char): float
    {
        if ($char === ' ') {
            return self::WIDTH_SPACE;
        }

        if (ctype_digit($char)) {
            return self::WIDTH_DIGIT;
        }

        if (mb_strtoupper($char) === $char && mb_strtolower($char) !== $char) {
            return self::WIDTH_UPPER;
        }

        return mb_strtolower($char) === $char && mb_strtoupper($char) !== $char ? self::WIDTH_LOWER : self::WIDTH_OTHER;
    }
}
