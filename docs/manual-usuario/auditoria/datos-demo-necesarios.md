# Auditoría: datos demo que necesitan las capturas

Entrada del diseño del poblado demo (Etapa 2). Para cada captura indica qué estado tiene que existir en la base.
«Hoy» es el día en que se ejecuta el poblado.

## 1. Lo que el esquema permite

- `estudiante`: `cod_sis` (hasta 15), `nombre` (50), apellidos (30 y 30), `correo_institucional`, `telefono`
  (**8 caracteres**, sin +591), `foto_url` y el CI cifrado con su huella. **No hay dirección.**
- `usuario`: nombre, apellidos, `correo`, `cod_sis`. **Sin dirección ni teléfono.**
- `ambiente`: `nro_aula` (10 como máximo), `capacidad` y `ubicacion` (texto libre).
- Solo el Auxiliar temporal guarda un teléfono con `+591`.
- **Decisión**: no hay direcciones de Cochabamba en los datos. Como `ambiente.ubicacion` existe, la zona aparece
  solo ahí, en la sede de cada facultad (ver §3).

## 2. Catálogo y período

- El catálogo real de la UMSS viene de `AcademicCatalogSeeder`. No se crea otro.
- Gestión 2026 en la base local: 1/2026 del 20/02 al 07/07; 4/2026 (Invierno) del 08/07 al 07/08; **2/2026
  vigente** del 08/08 al 31/12; 3/2026 (Verano) del 12/01 al 19/02.
- Los grupos del 1/2026 sirven para la pantalla «Período anterior: solo consulta» y para los exámenes viejos de la
  Central de riesgo.

## 3. Ambientes

- Códigos al estilo de la UMSS, número y letra, agrupados por facultad: por ejemplo `690A`, `690B`, `690C`,
  `691A`, `623`, `624`. Capacidades de 40 a 120.
- `ubicacion`: facultad, bloque y piso, más la zona de la sede (por ejemplo «Fac. de Ciencias y Tecnología, bloque
  690, planta baja · Campus Central, Las Cuadras»). No se afirma que el aula exista de verdad.

## 4. Capturas por capítulo y el estado que necesitan

| Cap. | Pantalla | Rol | Estado necesario |
|---|---|---|---|
| 4 | Inicio de sesión, error, demasiados intentos | — | Ninguno |
| 4 | Cambiar contraseña | Cualquiera | Una cuenta con contraseña temporal pendiente |
| 4 | Cuenta sin rol | — | Una cuenta sin rol |
| 5 | Registrar cuenta (3 pasos) | Adm. | Un código que precarga nombres (`ADM0002` o `10611`) y uno desconocido |
| 5 | Modificar rol, historial de roles | Adm. | Una cuenta con 2 o más cambios de rol; una sin rol |
| 5 | Asignaciones, Desvincular | Adm. | Ofertas en 2/2026; una materia con grupos; una desvinculada (Reactivar) |
| 5 | Registrar ambiente | Adm. | Unos 15 ambientes de 3 facultades |
| 5 | Central de riesgo, rectificación | Adm. | Los 7 casos de §5 |
| 5 | Bitácora, reporte, intentos ajenos | Adm. | Operaciones de varios días; intentos a exámenes ajenos |
| 6 | Materias, grupos, nómina | Doc. | 3 materias y 4 o 5 grupos; uno «Sin nómina»; uno de varias carreras; un CSV con errores en `figuras/` |
| 6 | Mis auxiliares | Doc. | 3 o 4 auxiliares fijos |
| 6 | Registrar, editar, cancelar examen | Doc. | Uno Programado editable dentro de unos días; uno Cancelado |
| 6 | Habilitados y distribución | Doc. | Programado con habilitados y no habilitados; 2 o 3 ambientes; capacidad insuficiente |
| 6 | Auxiliares del examen y temporales | Doc. | Examen de hoy con auxiliares y 2 Auxiliares temporales (uno desactivado) |
| 6 | Colaboradores, invitaciones | Doc. | Otro docente de la misma materia; invitaciones Pendiente, Aceptada, Rechazada y Sin efecto |
| 6 | Control de ingreso, seguimiento | Doc. | Un examen de hoy con el control abierto y otro En curso con ingresos a tiempo, con retraso, rechazos y no habilitados |
| 6 | Retrasos | Doc. | En curso con el ingreso ordinario cerrado; solicitudes Pendiente, Autorizada y Rechazada |
| 6 | Situación y estudiante excepcional | Doc. | En curso con un cambio de ambiente, una identidad observada y un excepcional; otro estudiante en SCIEM fuera del examen |
| 6 | Cronómetro, terminar, ampliar | Doc. | En curso con cronómetro; otro En curso con el fin programado pasado y sin ampliar |
| 6 | Revisar incidencias | Doc. | Pendientes (con y sin evidencia, con retiro) y revisadas (aprobadas y rechazadas) |
| 6 | Solicitudes de rectificación | Doc. | Pendiente, Aceptada, Rechazada y Vencida |
| 6 | Historial, reporte final | Doc. | 3 o más Finalizados (uno con cierre automático, uno ampliado), con incidencias |
| 6 | Solicitar registro previo | Doc. | Un grupo con Registrado, Enlace vigente, En cola, Pendiente, Error de envío y Requiere revisión |
| 7 | Mis exámenes, control en el celular | Aux. | Auxiliar con ambiente en el examen de hoy; otro sin ambiente |
| 7 | Nota del Auxiliar temporal | TMP | La cuenta temporal del examen de hoy, con contraseña conocida |
| 8 | Vista del Docente invitado | Inv. | Cuenta INV con un examen propio y una invitación aceptada |
| Ap. A | Registro de identidad (público) | Estudiante | Un enlace vigente con token conocido; uno usado; uno vencido |

## 5. Casos de la Central de riesgo

| Caso | Cómo se ve |
|---|---|
| Registro activo sin solicitud | Fila sin aviso; se puede rectificar |
| Solicitud pendiente | «Esperando confirmación del docente» (Adm.); tarjeta con «Vence en…» (Doc.) |
| Rechazada una vez | Rechazada con motivo e imagen; se puede enviar otra |
| Rechazada dos veces | Dos rechazos en el historial del mismo registro |
| Vencida | «Vencida»; el registro sigue en la Central |
| Aprobador inactivo | Rol docente cerrado hace 180 días o más: «… ya no es docente activo» y «Anular registro» |
| Rectificado | En «Registros rectificados»; en incidencias, «Aprobado · retirado de la Central de Riesgo» |

## 6. Fotos y archivos

- **Sin fotos de personas.** Sin foto, la ficha del control muestra las iniciales sobre el color de marca y «Sin
  fotografía» (`VerificationResult.tsx`). Es lo que verán casi todos los estudiantes.
- Los pocos estudiantes «Registrado» usan una silueta generada (sin rostro), porque el registro exige una imagen.
- Evidencias: imágenes neutras generadas (una hoja con fórmulas, un celular sobre un pupitre).
- `frontend/public/fotos-prueba/estudiante-9501.jpg` no se usa.

## 7. Reloj y scheduler

- **Decisión**: el contenedor `scheduler` se detiene durante cada sesión de capturas y se vuelve a levantar al
  terminar. Así ningún examen cambia de estado mientras se captura. El paso queda en la skill `sciem-manual`.
- Aun así, el poblado deja los exámenes de hoy con márgenes cómodos (el control abierto empieza 2 horas después
  de poblar; los En curso terminan 4 horas después).
