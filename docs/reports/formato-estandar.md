# Formato estándar de reportes de salida

Todos los reportes que SCIEM entrega en PDF siguen este formato (según el formato de reportes de la Ing. Jaldín y
el boceto del equipo). Hoy lo usan:

| HU | Reporte | Archivos |
|---|---|---|
| HU-051 | Reporte final del examen | PDF y Excel |
| HU-063 | Reporte de incidencias | PDF y Excel |
| HU-068 | Reporte de bitácora | PDF y Excel |

## Medidas

| Elemento | Valor |
|---|---|
| Hoja | Carta vertical (21,6 × 27,9 cm) |
| Márgenes | Izquierdo 2 cm · superior 1,5 cm · derecho 1,5 cm · inferior 1,5 cm |
| Fuente | Helvetica (el respaldo Arial del estándar: dompdf no trae Inter). Poppins solo en el logo |
| Tamaños | Título 12 · subtítulo 9,5 · grupo 8,8 · columnas 7 · detalle 7,6 · auditoría 7,5 · pie 6,8 pt |
| Colores | Texto `#2C2C2C` · títulos `#05383E` · líneas `#005E68` · bordes `#DDDDDD` |
| Estados | Etiqueta de color solo en la celda: Aprobada rojo · Pendiente ámbar · Rechazada y No reportado gris · A tiempo verde |
| Fechas | dd/mm/aaaa hh:mm, 24 h, hora de La Paz |

## Partes de cada hoja

1. **Logo** a la izquierda: logotipo horizontal de Berto a color, 11 mm de alto
   (`backend/resources/reports/sciem-logo.png`, copia de `docs/branding/logo/kit/png/sciem-horizontal-color-claro.png`).
2. **Título** centrado en MAYÚSCULAS; debajo el **subtítulo** y, si el reporte usa fechas, el **rango**.
3. **Datos de auditoría** a la derecha: Pág. X de N · Fecha · Hora · Usuario (código SIS de quien lo generó).
4. Doble línea de cierre del encabezado.
5. **Parámetros** a la izquierda, en MAYÚSCULAS (FACULTAD, CARRERA, TIPO…). Si se eligió todo: «TODAS» o «TODOS».
   Si se filtró una sola opción (una carrera), esa columna se quita de la tabla.
6. **Encabezado de columnas**: fondo `#D8ECEE`, línea inferior `#005E68`.
7. **Título de grupo** (INCIDENCIA: …, GRUPO …) con línea debajo. La numeración Nº vuelve a 1 en cada grupo.
8. **Detalle**: filas de 6 mm. Un texto que no entra en su columna se recorta con «…».
9. **Total del grupo** con línea arriba; un salto de línea y sigue el siguiente grupo en la misma hoja.
10. **Total general** con línea arriba y doble subrayado. Resumen y gráficos, si hay, en hoja nueva.
    Cierra con «*** FIN DEL REPORTE ***».
11. **Pie**: «SCIEM · Sistema de Control de Ingreso a Exámenes Masivos».

Un grupo sin filas se imprime igual, con «Sin registros» y su total en 0.

## Cuando hay varias hojas

- En cada hoja se repiten el encabezado, los parámetros y el encabezado de columnas.
- Si un grupo se corta, la hoja siguiente empieza con su título y «(continuación)»; el Nº sigue contando.
- Al pie de la hoja cortada: «Continúa en la página siguiente…».
- La última fila de un grupo nunca se separa de su total.
- La última fila del último grupo va junto con su total y el total general: el total general nunca queda solo.
- Un título de grupo nunca queda solo al final de la hoja: si no entran 2 filas debajo, pasa a la siguiente.
- Cada reporte es un documento aparte y empieza en Pág. 1.

## Cómo está hecho

| Pieza | Qué hace |
|---|---|
| `App\Support\Reports\ReportBuilder` | Arma el cuerpo en orden: `section`, `table`, `group`, `row`, `subtotal`, `gap`, `total`, `totalRow`, `emptyNotice`, `chart`, `pageBreak`, `end` |
| `App\Support\Reports\ReportLayout` | Reparte las líneas en hojas con alturas fijas y aplica las reglas de varias hojas |
| `App\Support\Reports\ReportPdf` | Agrega encabezado, logo y datos de auditoría y genera el PDF con dompdf |
| `resources/views/reports/standard.blade.php` | La única vista de los reportes en PDF |

El reparto en hojas se calcula en PHP, no en dompdf: así se sabe el total de hojas («Pág. 1 de N») y dónde poner
«(continuación)». Por eso **las alturas de `ReportLayout::HEIGHTS` deben coincidir con las de la vista**.

Para un reporte nuevo, el Service del PDF arma el encabezado y el cuerpo:

```php
$body = (new ReportBuilder())->table([
    ['titulo' => 'Nº', 'ancho' => 8, 'alinear' => 'cen'],
    ['titulo' => 'Estudiante', 'ancho' => 172.9],
]);

$body->group('Grupo 1')
    ->row(['1', 'ANA ROJAS'])
    ->row(['2', 'BETO PAZ'], 'reporte') // última fila: no se separa de sus totales
    ->subtotal('Total grupo 1:', 2)
    ->gap()
    ->total('TOTAL GENERAL:', 2)
    ->end();

$document = $this->pdf->document([
    'titulo' => 'Mi reporte',
    'subtitulo' => 'Gestión 2/2026',
    'rango' => 'Del 01/11/2026 al 30/11/2026',
    'parametros' => [['Facultad' => 'Todas', 'Carrera' => 'Todas']],
], $body, $userId);

return $this->pdf->render($document, 'mi-reporte.pdf');
```

Los anchos de una tabla suman 180,9 mm (`ReportLayout::CONTENT_WIDTH`). Una celda puede ser un texto o
`['texto' => 'Aprobada', 'estado' => 'ok'|'alerta'|'riesgo'|'neutro', 'detalle' => '…']`.

Las pruebas revisan el HTML con `ReportPdf::html($document)`, sin pasar por dompdf.
