# Reporte de incidencias (HU-063)

Reemplaza al reporte de intentos de ingreso a exámenes ajenos. Solo el **Administrador**.

Reúne, por tipo de incidencia:

- Los **reportes de falta** de estudiantes (`reporte_estudiante`), con su tipo del catálogo `tipo_falta` y su estado
  de revisión (HU-045): Pendiente, Aprobada o Rechazada. Solo un reporte aprobado entra a la Central de Riesgo.
- Los **intentos de ingreso a un examen ajeno** (`intento_ingreso` con motivo `NO_PERTENECE`) que nadie reportó,
  como «Intento de ingreso a examen ajeno» con estado «No reportado». Un intento que sí se reportó ya figura con el
  tipo y el estado de su reporte: no se cuenta dos veces.

Un intento ajeno no es una falta por sí solo (puede ser un error de aula u horario). Pasa a ser incidencia cuando el
auxiliar o el docente lo reporta con un tipo (por ejemplo, suplantación de identidad si alguien quiso rendir por
otro), y llega a la Central de Riesgo solo si el docente aprueba ese reporte.

La facultad y la carrera son las **del examen**. El rango se interpreta en hora de La Paz.

Vista: `/reportes/incidencias` (menú › Historial, auditoría y reportes › Reporte de incidencias).

## Filtros (query string)

| Parámetro | Obligatorio | Valores |
|---|---|---|
| `desde`, `hasta` | Sí | `AAAA-MM-DD`; `hasta` no puede ser anterior a `desde` |
| `facultad` | No | `id_facultad` |
| `carrera` | No | `id_carrera` (la vista solo ofrece las de la facultad elegida) |
| `tipo` | No | `id_falta` del catálogo o `AJENO` |
| `estado` | No | `APROBADO`, `PENDIENTE`, `RECHAZADO` o `NO_REPORTADO` |
| `page`, `per_page` | No | Solo en el listado (por defecto 10, máximo 50) |

## `GET /api/reportes/incidencias`

```json
{
  "data": [
    {
      "origen": "REPORTE", "id": 9921, "fecha": "15/10/2026 08:12", "cod_sis": "202178004",
      "estudiante": "Sergio Vargas Ibáñez", "carrera": "Ing. de Sistemas", "examen": "Base de Datos I – 1P",
      "tipo": "Suplantación de identidad", "estado": "APROBADO", "estado_etiqueta": "Aprobada"
    }
  ],
  "meta": {
    "current_page": 1, "last_page": 1, "per_page": 10, "from": 1, "to": 1,
    "total": 1, "total_estudiantes": 1, "total_aprobadas": 1, "total_pendientes": 0,
    "total_rechazadas": 0, "total_no_reportadas": 0
  }
}
```

Orden: tipos del catálogo por nombre, los intentos no reportados al final y, dentro de cada tipo, por fecha.

## `GET /api/reportes/incidencias/pdf` y `/excel`

Mismos filtros, sin `page`. Archivo `reporte-incidencias-AAAAMMDD-AAAAMMDD.pdf` / `.xlsx`.

- **PDF** con el formato estándar (`docs/reports/formato-estandar.md`): una sección por tipo con su total, después
  la siguiente; total general y, en hoja nueva, el resumen: **por carrera** con gráfico de barras si se pidieron
  todas las carreras, o **por tipo y estado** si se eligió una carrera (entonces la columna Carrera no se imprime).
- **Excel**: hoja «Incidencias» con el mismo orden que el PDF y hoja «Detalle» con una fila por incidencia y
  autofiltro.

401 sin sesión · 403 si no es Administrador · 422 con fechas, tipo o estado no válidos.

## Catálogo de tipos de falta

La lista oficial está en `backend/app/Support/FaultTypeCatalog.php` y es la **única fuente de verdad**: la migración
y `db:seed` la aplican en cada despliegue, así que un cambio hecho a mano en `tipo_falta` se revierte. Un tipo que no
esté en la lista se **desactiva**, nunca se borra: los reportes antiguos conservan su tipo y su nombre. Una fila con
el mismo nombre salvo mayúsculas, tildes o espacios en los extremos se reconoce como la misma y toma el nombre oficial.

| Contexto (`contexto`) | Tipos |
|---|---|
| `INGRESO` | Sin documento de identidad · Intento de ingreso indebido · Ingreso al aula sin permiso · Documento de identidad falso |
| `EN_CURSO` | Copia en examen · Uso de celular o dispositivo · Comunicación no autorizada · Abandono del ambiente · Agresión o amenaza |
| `AMBOS` | Suplantación de identidad · Material no permitido · Desacato a indicaciones · Otra falta |

Para cambiar el catálogo se edita esa clase (nombres de hasta 30 caracteres) y se despliega.

### `GET /api/tipos-falta`

| Parámetro | Respuesta |
|---|---|
| `contexto=INGRESO` | Activos del control de ingreso y compartidos. Lo usan el control de ingreso y el ingreso con retraso |
| `contexto=EN_CURSO` | Activos del examen en curso y compartidos |
| *(sin parámetro)* | Todos, incluidos los inactivos: filtros de reportes y de la Central de Riesgo |

Cada elemento trae `id_falta`, `nombre`, `descripcion`, `contexto`, `activo` y `es_otra`. El orden es por nombre, con
el marcado `es_otra` («Otra falta») al final.

Al crear un reporte, un tipo inactivo o de otro contexto responde **422** con «El tipo de falta seleccionado no está
disponible para este reporte.». La revisión del docente (HU-045) aprueba o rechaza: no cambia el tipo.
