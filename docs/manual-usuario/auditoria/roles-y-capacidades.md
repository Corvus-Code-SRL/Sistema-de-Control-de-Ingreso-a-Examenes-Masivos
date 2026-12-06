# Auditoría: roles, capacidades y acceso al sistema

Fuente: `develop` (`f3d75642`). Cada dato lleva el archivo de origen. Esto es un insumo del manual, no
es el manual.

## 1. Roles

`backend/database/seeders/RoleSeeder.php`. Los nombres son los que la interfaz muestra en
`auth.types.ts` (`RoleName`).

| Rol en el sistema | Nombre en el manual | Descripción en la base | Área de la interfaz (`areaForRole`) | Pantalla de inicio (`destination.ts`) |
|---|---|---|---|---|
| Administrador | Administrador | Gestión global del sistema, seguridad y administración de usuarios. | administrador | `/cuentas/nueva` |
| Docente | Docente | Gestión de exámenes, grupos y supervisión académica. | docente | `/materias` |
| Invitado | Docente invitado | Docente invitado sin código SIS: enseña y toma exámenes, sin acceso a la Central de Riesgo. | docente | `/materias` |
| Auxiliar | Auxiliar | Apoyo en el control de ingreso y supervisión durante exámenes. | auxiliar | `/` → `/mis-examenes` |
| Auxiliar temporal | Auxiliar temporal | Ayuda en la puerta de un solo examen, hasta el final del día del examen. | auxiliar | `/` → `/mis-examenes` |

- **Estudiante**: no tiene cuenta ni inicio de sesión. Solo interviene en el registro de identidad
  por enlace (HU-069), que es una página pública (`IDENTITY_REGISTRATION_PATH`, fuera de `AreaRoutes`).
  En el manual figura como participante, no como usuario. Ver `modulos.md` §9.
- **Postulante (Admissions)**: los features `admissions` y `risk-center/admission` del frontend solo
  tienen un `index.ts` vacío y no hay ninguna ruta. Queda **fuera del manual**.

## 2. Capacidades por rol

Fuente única: `backend/config/sciem.php` (`access`, `capacidades`, `permisos_propios`). El espejo
`frontend/src/features/auth/capabilities.ts` se compara con ella en `capabilities.access.test.ts`.
El menú y las rutas se filtran por capacidad, no por el nombre del rol.

| Función (`access`) | Capacidad | Adm. | Doc. | Doc. invitado | Aux. | Aux. temporal |
|---|---|:-:|:-:|:-:|:-:|:-:|
| teaching | grupos.gestionar, examenes.gestionar, ingreso.operar, incidencias.registrar, situaciones.registrar | | X | X | | |
| exam_assistants | auxiliares.examen | | X | X | | |
| incidents | incidencias.revisar | | X | X | | |
| risk_center | riesgo.consultar | X | X | | | |
| group_assistants | auxiliares.gestionar | | X | | | |
| report_assistant | auxiliares.reportar | | X | | | |
| special_cases | casos-especiales.gestionar | | X | | | |
| invite_teachers | docentes.invitar | | X | | | |
| audit_log | bitacora.consultar | X | | | | |
| risk_rectify | riesgo.rectificar | X | | | | |
| risk_rectify_confirm | riesgo.confirmar_rectificacion | | X | X | | |
| exam_timer | examenes.controlar-tiempo | | X | X | | |
| eligible_list | examenes.cargar-habilitados | | X | X | | |
| room_distribution | examenes.distribuir-habilitados | | X | X | | |
| temporary_assistants | auxiliares.temporales | | X | X | | |
| exam_attendance | examenes.consultar-seguimiento-ingreso | | X | X | X | X |
| exam_extension | examenes.ampliar-horario | | X | X | | |
| exam_schedule | examenes.consultar-horario | | X | X | | |
| assistant_schedule | asignaciones.horario | | | | X | X |
| own_administrador | administracion.gestionar | X | | | | |
| own_auxiliar | ingreso.operar, incidencias.registrar, situaciones.registrar, asignaciones.consultar, ingreso.puerta | | | | X | |
| own_auxiliar_temporal | ingreso.operar, ingreso.puerta | | | | | X |

Lo que **no** puede hacer el Docente invitado, según el comentario de `sciem.php`: consultar la Central de
riesgo, gestionar auxiliares de grupo, reportar auxiliares, aceptar casos especiales (estudiante
excepcional) e invitar a otros docentes («mientras no haya una decisión de producto»). Sí confirma o
rechaza rectificaciones de los reportes que él aprobó.

El Docente **no** tiene `ingreso.puerta` ni `asignaciones.consultar`. Esas capacidades solo abren las
secciones del menú del Auxiliar.

## 3. Códigos de acceso

| Tipo de cuenta | Formato | Fuente |
|---|---|---|
| Auxiliar | 9 dígitos, con un año de 1990 al actual seguido de 5 dígitos, o 8 dígitos que empiezan con 9 | `app/Support/SisCodeFormat.php` |
| Administrador | Letras seguidas de dígitos (ej. `ADM0001`, `ADM13352440`) | `SisCodeFormat.php` |
| Docente | Alfanumérico de 3 a 15 caracteres, sin formato fijo (hay códigos numéricos como `10452`) | `SisCodeFormat.php` |
| Docente invitado | `INV` + un dígito de 1 a 9 + 3 dígitos (`INV[1-9][0-9]{3}`), generado por el sistema | `StoreUserRequest.php:60`, `SisCode::GUEST_PREFIX` |
| Auxiliar temporal | `TMP` + un número de 1000 a 9999, generado por el sistema | `sciem.auxiliar_temporal` |
| Estudiante (nómina) | Solo dígitos: 9 hoy y 8 antes del 2000 (la configuración acepta de 8 a 12) | `sciem.estudiante_cod_sis` |
| Estudiante (control de ingreso) | Exactamente 9 dígitos: «El código SIS debe tener exactamente 9 dígitos.» | `VerifyStudentRequest.php:30` |

- Ningún código de cuenta puede empezar con `INV` ni con `TMP`. Están reservados.
- **Mayúsculas**: `SisCode::normalize` recorta, pasa a mayúsculas y colapsa los espacios. `adm0001` y
  `ADM0001` son la misma cuenta, así que el código **no distingue mayúsculas**.
- Formato que valida el formulario de inicio de sesión (`features/auth/lib/sis.ts`): «El código no
  tiene un formato válido. Use de 3 a 15 letras o dígitos, sin espacios ni guiones.»
- **Cuenta de sistema**: es `sciem.cuentas_sistema`, por defecto `000000000`. Nunca inicia sesión;
  `AuthService` la rechaza con el mismo mensaje que una contraseña incorrecta.

## 4. Inicio de sesión (`features/auth/components/LoginForm.tsx`)

- Campos: **Código SIS** \*, con el texto de ayuda «Su código institucional», y **Contraseña** \*,
  con «Su contraseña».
- Botón: **Ingresar**. Mientras procesa muestra «Verificando…» y, si falla la conexión, «Reintentar».
- Subtítulo: «Use su código SIS y su contraseña institucional.»
- Mensajes:
  - Los dos campos vacíos: «Complete los dos campos para continuar». Por campo: «Ingrese su código
    SIS.» y «Ingrese su contraseña.».
  - Datos incorrectos: «Código SIS o contraseña incorrectos», con el texto «Revise los datos e intente
    de nuevo. Después de 10 intentos deberá esperar un minuto.».
  - Demasiados intentos: «Demasiados intentos», con una cuenta regresiva («Podrá reintentar en…»). El
    límite es `rate_limits.login_account` = 10 por minuto por código e IP, y `login_ip` = 300.
  - Sin conexión: «No se pudo conectar con el servidor», con «Revise su conexión e intente de nuevo.
    Sus datos no se enviaron.».
  - Sesión vencida: «Su sesión expiró», con «Inicie sesión de nuevo para continuar. Volverá a la
    pantalla en la que estaba.».
  - Error genérico: «No se pudo iniciar sesión».
  - Olvido de contraseña (no hay recuperación automática): «Si olvidó su contraseña, pida al
    Administrador de su facultad que la restablezca…».
- Paneles de estado (`LoginStatePanels.tsx`):
  - «Su cuenta está inactiva», con los botones «Escribir al Administrador» y «Usar otra cuenta».
  - «Su cuenta todavía no tiene un rol», con «Solicitar la asignación de rol» y «Volver».
  - «Ingreso correcto», con el texto «Abriendo su inicio…».
  - Cuenta temporal vencida: «Esta cuenta temporal ya no está vigente.».
- Los botones de soporte abren el correo del usuario con un asunto ya escrito
  (`features/auth/lib/support.ts`).
- La pantalla de inicio de sesión muestra a Berto, la mascota, con frases al azar (`BertoGreeting.tsx`).

## 5. Contraseña temporal y cambio obligatorio

- Si `debe_cambiar_contrasenia` está activo, la sesión solo abre `/cambiar-contrasena` y cualquier
  otra URL vuelve allí (`AppRouter.tsx`, `PasswordChangeRoutes`).
- Pantalla **Cambiar contraseña**: campos «Contraseña temporal», «Contraseña nueva» y «Confirmar
  contraseña nueva»; botones «Cambiar contraseña» (mientras procesa, «Guardando…») y «Cerrar sesión».
- Reglas: al menos 8 caracteres, distinta de la temporal, y la confirmación debe coincidir
  (`ChangePasswordRequest.php`: `min:8`, `confirmed`, `different`). Mensajes copiados del código:
  «La contraseña nueva debe tener al menos 8 caracteres.», «La contraseña nueva debe ser distinta de
  la temporal.», «La confirmación no coincide con la contraseña nueva.».
- Al cambiar la contraseña se cierran las **otras** sesiones de la cuenta (`docs/database/sesiones.md`).

## 6. Sesión y cierre de sesión

- La sesión dura 12 horas (`SANCTUM_TOKEN_EXPIRATION` = 720 minutos). La tarea horaria
  `close-expired-sessions` la marca como `EXPIRADA`.
- El token viaja en una cookie httpOnly (`sciem_token`).
- Cerrar sesión: diálogo «¿Cerrar sesión?», con «Tendrá que ingresar de nuevo con su código SIS y su
  contraseña.» y los botones «Cerrar sesión» y «Cerrando sesión…» (`LogoutConfirmDialog.tsx`).
- Si la cuenta se deshabilita, la siguiente petición cierra la sesión (`REVOCADA`).
- Todo inicio y cierre de sesión queda en la Bitácora (`INICIO_SESION`, `CIERRE_SESION`,
  `INICIO_SESION_FALLIDO`).
- Si alguien abre una ruta sin la capacidad necesaria, ve «Acceso restringido» o «Sin permiso» en el
  celular (`ProtectedRoute.tsx`).

## 7. Tema

El modo oscuro sigue la preferencia del sistema operativo (`@media (prefers-color-scheme: dark)` en
`index.css`). No hay interruptor en la interfaz. El manual usa capturas del tema claro.
