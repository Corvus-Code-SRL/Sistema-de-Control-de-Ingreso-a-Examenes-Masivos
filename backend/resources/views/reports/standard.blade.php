{{--
    Formato estándar de los reportes de salida (docs/reports/formato-estandar.md).
    Las alturas de cada línea deben coincidir con App\Support\Reports\ReportLayout::HEIGHTS: el reparto en hojas
    se calcula allí, no aquí. Con bordes, la altura es contenido + borde (dompdf usa content-box).
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $report['titulo'] }}</title>
    <style>
        @page { margin: 15mm 15mm 15mm 20mm; }
        {{-- Sin «* { margin: 0 }»: en dompdf ese selector también pisa los márgenes de la hoja. --}}
        body, div, table, tr, th, td, span, b, img { margin: 0; padding: 0; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 7.6pt; color: #2C2C2C; }
        table { border-collapse: collapse; }

        .pie {
            position: fixed; left: 0; right: 0; bottom: 0; height: 5.8mm;
            border-top: 0.2mm solid #DDDDDD; padding-top: 1.2mm;
            font-size: 6.8pt; color: #6C757D;
        }
        .pagina { page-break-after: always; }
        .pagina-ultima { page-break-after: auto; }

        .cabecera { width: 100%; height: 18mm; }
        .cabecera td { vertical-align: top; }
        .cabecera .logo { width: 40mm; padding-top: 0.5mm; }
        .cabecera .logo img { height: 11mm; }
        .cabecera .centro { text-align: center; padding: 0 3mm; }
        .centro-contenido { height: 17mm; overflow: hidden; }
        .cabecera .auditoria { width: 36mm; }
        .titulo { font-size: 12pt; font-weight: bold; text-transform: uppercase; color: #05383E; }
        .subtitulo { font-size: 9.5pt; font-weight: bold; text-transform: uppercase; margin-top: 1mm; }
        .rango { font-size: 8.5pt; font-weight: bold; text-transform: uppercase; margin-top: 1.2mm; }
        .sello { font-size: 7.5pt; }
        .sello td { padding-bottom: 0.6mm; }
        .sello .etiqueta { width: 13mm; font-weight: bold; color: #6C757D; }
        .raya-gruesa { height: 0; border-top: 0.6mm solid #005E68; margin-top: 1mm; }
        .raya-fina { height: 0; border-top: 0.2mm solid #005E68; margin-top: 0.5mm; }

        .parametros { width: 100%; height: 6.8mm; border-bottom: 0.2mm solid #DDDDDD; }
        .parametros td {
            font-size: 8pt;
            text-transform: uppercase;
            vertical-align: middle;
            padding-right: 9mm;
            white-space: nowrap;
        }
        .parametros b { color: #05383E; }

        .cuerpo { padding-top: 3mm; overflow: hidden; }

        .tabla { width: 100%; }
        .tabla th {
            height: 7.7mm; padding: 0 1.1mm; background: #D8ECEE; color: #05383E;
            font-size: 6.9pt; font-weight: bold; text-transform: uppercase; text-align: left;
            vertical-align: middle; border-bottom: 0.3mm solid #005E68;
        }
        .tabla td {
            height: 5.85mm; padding: 0 1.1mm; white-space: nowrap; overflow: hidden;
            vertical-align: middle; border-bottom: 0.15mm solid #E6E6E6;
        }
        .tabla tr.total-fila td {
            height: 6.8mm; font-weight: bold; font-size: 8.5pt;
            border-top: 0.3mm solid #2C2C2C; border-bottom: 0.9mm double #2C2C2C;
        }
        .der, .tabla .der { text-align: right; }
        .cen, .tabla .cen { text-align: center; }
        .detalle { color: #6C757D; }

        .estado { font-size: 6.8pt; font-weight: bold; padding: 0.3mm 1.4mm; }
        .estado-ok { background: #DFF1E7; color: #15803D; }
        .estado-alerta { background: #FFF4CC; color: #8A6500; }
        .estado-riesgo { background: #FDE2E1; color: #D92D20; }
        .estado-neutro { background: #EEF1F2; color: #6C757D; }

        .grupo {
            height: 5.5mm; padding-top: 2.2mm; border-bottom: 0.3mm solid #005E68;
            font-size: 8.8pt; font-weight: bold; text-transform: uppercase; color: #05383E;
        }
        .grupo .nota { font-size: 7.5pt; font-weight: normal; text-transform: none; color: #6C757D; }
        .seccion {
            height: 6.6mm;
            padding-top: 2.4mm;
            font-size: 9pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #05383E;
        }
        .espacio { height: 5mm; }
        .linea-total { width: 100%; }
        .linea-total td { font-weight: bold; vertical-align: middle; text-align: right; }
        .linea-total .valor { width: 18mm; }
        .subtotal td { height: 6.7mm; font-size: 8pt; border-top: 0.3mm solid #2C2C2C; }
        .total td {
            height: 6.8mm;
            font-size: 9pt;
            border-top: 0.3mm solid #2C2C2C;
            border-bottom: 0.9mm double #2C2C2C;
        }
        .vacio {
            height: 11.6mm; border: 0.2mm dashed #CCCCCC; text-align: center; line-height: 11.6mm;
            font-size: 8pt; color: #6C757D; text-transform: uppercase;
        }
        .continua {
            height: 5mm;
            padding-top: 1mm;
            text-align: right;
            font-size: 7pt;
            font-style: italic;
            color: #6C757D;
        }
        .fin {
            height: 10mm;
            line-height: 10mm;
            text-align: center;
            font-size: 7.5pt;
            color: #6C757D;
            letter-spacing: 0.6pt;
        }

        .grafico { border: 0.2mm solid #DDDDDD; padding: 2mm 3mm; margin-top: 2mm; }
        .grafico .titulo-grafico {
            height: 5mm;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #05383E;
        }
        .barras { width: 100%; }
        .barras td { height: 6mm; vertical-align: middle; }
        .barras .etiqueta { width: 42mm; white-space: nowrap; overflow: hidden; }
        .barras .valor { width: 22mm; text-align: right; font-weight: bold; }
        .segmentos { height: 3.6mm; }
        .segmentos td { height: 3.6mm; }
        .leyenda { height: 5mm; padding-top: 1.5mm; font-size: 6.8pt; }
        .leyenda .muestra { display: inline-block; width: 2.6mm; height: 2.6mm; margin-right: 1mm; }
        .leyenda span.item { margin-right: 4mm; }
    </style>
</head>
<body>
    <div class="pie">SCIEM · Sistema de Control de Ingreso a Exámenes Masivos</div>

    @php($total = count($report['paginas']))

    @foreach ($report['paginas'] as $number => $segments)
        <div class="{{ $number + 1 === $total ? 'pagina-ultima' : 'pagina' }}">
            <table class="cabecera">
                <tr>
                    <td class="logo">
                        @if ($report['logo'])
                            <img src="{{ $report['logo'] }}" alt="SCIEM">
                        @else
                            <span class="titulo">SCIEM</span>
                        @endif
                    </td>
                    <td class="centro">
                        {{-- Alto fijo: un nombre de examen muy largo no puede empujar la hoja. --}}
                        <div class="centro-contenido">
                            <div class="titulo">{{ $report['titulo'] }}</div>
                            <div class="subtitulo">{{ $report['subtitulo'] }}</div>
                            @if ($report['rango'])
                                <div class="rango">{{ $report['rango'] }}</div>
                            @endif
                        </div>
                    </td>
                    <td class="auditoria">
                        <table class="sello">
                            <tr><td class="etiqueta">Pág.:</td><td>{{ $number + 1 }} de {{ $total }}</td></tr>
                            <tr><td class="etiqueta">Fecha:</td><td>{{ $report['sello']['fecha'] }}</td></tr>
                            <tr><td class="etiqueta">Hora:</td><td>{{ $report['sello']['hora'] }}</td></tr>
                            <tr><td class="etiqueta">Usuario:</td><td>{{ $report['sello']['usuario'] }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>
            <div class="raya-gruesa"></div>
            <div class="raya-fina"></div>

            @foreach ($report['parametros'] as $line)
                <table class="parametros">
                    <tr>
                        @foreach ($line as $label => $value)
                            <td><b>{{ $label }}:</b> {{ $value }}</td>
                        @endforeach
                        <td style="width: 100%;"></td>
                    </tr>
                </table>
            @endforeach

            @php($alignments = ['der' => 'der', 'cen' => 'cen'])
            <div class="cuerpo" style="height: {{ $report['alto_cuerpo'] }}mm;">
                @foreach ($segments as $segment)
                    @switch($segment['tipo'])
                        @case('tabla')
                            {{-- Ancho en cada celda (menos 2 × 1,1 mm de relleno): dompdf no respeta <col>. --}}
                            <table class="tabla">
                                @if ($segment['encabezado'])
                                    <tr>
                                        @foreach ($segment['columnas'] as $column)
                                            @php($alignment = $alignments[$column['alinear'] ?? 'izq'] ?? '')
                                            <th class="{{ $alignment }}" style="width: {{ $column['ancho'] - 2.2 }}mm;">
                                                {{ $column['titulo'] }}
                                            </th>
                                        @endforeach
                                    </tr>
                                @endif
                                @foreach ($segment['filas'] as $row)
                                    <tr class="{{ $row['total'] ? 'total-fila' : '' }}">
                                        @foreach ($row['celdas'] as $index => $cell)
                                            @php($column = $segment['columnas'][$index])
                                            @php($alignment = $alignments[$column['alinear'] ?? 'izq'] ?? '')
                                            @php($detail = $cell['detalle'] ? ' · ' . $cell['detalle'] : '')
                                            <td class="{{ $alignment }}" style="width: {{ $column['ancho'] - 2.2 }}mm;">
                                                @if ($cell['estado'])
                                                    <span class="estado estado-{{ $cell['estado'] }}">
                                                        {{ $cell['texto'] }}
                                                    </span>
                                                @else
                                                    {{ $cell['texto'] }}
                                                @endif
                                                <span class="detalle">{{ $detail }}</span>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </table>
                            @break

                        @case('grupo')
                            <div class="grupo">
                                {{ $segment['texto'] }}
                                @if ($segment['continuacion'] ?? false)
                                    <span class="nota">(continuación)</span>
                                @elseif ($segment['nota'] ?? null)
                                    <span class="nota">{{ $segment['nota'] }}</span>
                                @endif
                            </div>
                            @break

                        @case('subtotal')
                            <table class="linea-total subtotal">
                                <tr>
                                    <td>{{ $segment['texto'] }}</td>
                                    <td class="valor">{{ $segment['valor'] }}</td>
                                </tr>
                            </table>
                            @break

                        @case('total')
                            <table class="linea-total total">
                                <tr>
                                    <td>{{ $segment['texto'] }}</td>
                                    <td class="valor">{{ $segment['valor'] }}</td>
                                </tr>
                            </table>
                            @break

                        @case('seccion')
                            <div class="seccion">{{ $segment['texto'] }}</div>
                            @break

                        @case('espacio')
                            <div class="espacio"></div>
                            @break

                        @case('vacio')
                            <div class="vacio">{{ $segment['texto'] }}</div>
                            @break

                        @case('continua')
                            <div class="continua">Continúa en la página siguiente…</div>
                            @break

                        @case('fin')
                            <div class="fin">*** FIN DEL REPORTE ***</div>
                            @break

                        @case('barras')
                            @php($amounts = array_map('array_sum', array_column($segment['barras'], 'valores')))
                            @php($largest = max(1, ...($amounts ?: [0])))
                            @php($sum = max(1, array_sum($amounts)))
                            <div class="grafico" style="height: {{ $segment['alto'] - 6.4 }}mm;">
                                <div class="titulo-grafico">{{ $segment['texto'] }}</div>
                                <table class="barras">
                                    @foreach ($segment['barras'] as $bar)
                                        @php($amount = array_sum($bar['valores']))
                                        <tr>
                                            <td class="etiqueta">{{ $bar['etiqueta'] }}</td>
                                            <td>
                                                @if ($amount > 0)
                                                    @php($length = round($amount / $largest * 100, 2))
                                                    <table class="segmentos" style="width: {{ $length }}%;">
                                                        <tr>
                                                            @foreach ($bar['valores'] as $series => $value)
                                                                @if ($value > 0)
                                                                    @php($share = round($value / $amount * 100, 2))
                                                                    @php($color = $segment['series'][$series]['color'])
                                                                    @php($css = "width:{$share}%;background:{$color}")
                                                                    <td style="{{ $css }}"></td>
                                                                @endif
                                                            @endforeach
                                                        </tr>
                                                    </table>
                                                @endif
                                            </td>
                                            @php($percentage = number_format($amount / $sum * 100, 1))
                                            <td class="valor">{{ $amount }} ({{ $percentage }}%)</td>
                                        </tr>
                                    @endforeach
                                </table>
                                <div class="leyenda">
                                    @foreach ($segment['series'] as $series)
                                        <span class="item">
                                            <span class="muestra" style="background: {{ $series['color'] }};"></span>
                                            {{ $series['nombre'] }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                            @break
                    @endswitch
                @endforeach
            </div>
        </div>
    @endforeach
</body>
</html>
