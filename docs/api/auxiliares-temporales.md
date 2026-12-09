# Auxiliares temporales

El docente dueño de un examen crea una cuenta de ayuda en la puerta, sin código SIS (por ejemplo, un familiar). La
cuenta sirve solo para ese examen y en un solo ambiente, y vence a las 23:59:59 (America/La_Paz) del día del examen.
Después queda desactivada y no se reutiliza.

## Endpoints

Todos exigen sesión (`auth:sanctum`) y que el usuario sea el docente que creó el examen; un colaborador
recibe 403. Los ids son numéricos (`[0-9]{1,9}`) y los de usuario, UUID.

| Método | Ruta                                                                      | Acción                                                                      |
| ------ | ------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| GET    | `/api/examenes/{exam}/auxiliares-temporales`                              | Lista con `estado`, `nombre_examen`, `editable`, `ambientes` y `auxiliares` |
| POST   | `/api/examenes/{exam}/auxiliares-temporales`                              | Crea la cuenta y devuelve las credenciales                                  |
| POST   | `/api/examenes/{exam}/auxiliares-temporales/{user}/regenerar-contrasenia` | Nueva contraseña                                                            |
| POST   | `/api/examenes/{exam}/auxiliares-temporales/{user}/desactivar`            | Cierra la cuenta                                                            |

### Crear

Cuerpo: `nombre`, `apellidos`, `ci` (obligatorios), `telefono` (opcional) e `id_ambiente`. Con un solo ambiente se
asigna solo; con varios es obligatorio y debe ser del examen. No se repite el CI vigente dentro del mismo examen. El CI solo se guarda como huella (RNF-08): ninguna respuesta lo devuelve.

Respuesta 201: `{ data: { id_usuario, nombre_completo, cod_sis, id_ambiente, contrasenia } }`. La contraseña
solo aparece en esta respuesta y en la de regeneración: se guarda con hash y nunca llega a logs ni a la bitácora.

### Errores

| Código | Caso                                                            |
| ------ | --------------------------------------------------------------- |
| 403    | No es el dueño del examen                                       |
| 404    | La cuenta no es un auxiliar temporal de ese examen              |
| 409    | Examen finalizado o cancelado; cuenta ya cerrada                |
| 422    | Validación de campos; quitar un ambiente con un temporal activo |

## Vigencia

El vencimiento no se guarda: se deriva de `examen.fecha` y `sciem.auxiliar_temporal.hora_fin`. La tarea programada
`expire-temporary-assistants` cierra las cuentas vencidas (motivo `VENCIDO`), y el middleware `EnsureAccountIsActive`
rechaza el acceso con 403 `cuenta_temporal_vencida`: «Esta cuenta temporal ya no está vigente.». Cancelar el examen
cierra las cuentas con motivo `EXAMEN_CANCELADO`; desactivar, con `DESACTIVADO`.

## Acceso del rol «Auxiliar temporal»

Solo ve su examen: Control de ingreso (verificar, confirmar, rechazar, reportar un rechazo, tipos de falta), Control
del examen (totales de su ambiente y el cronómetro de solo lectura), Seguimiento de ingreso (los estudiantes de su
ambiente, los que no tienen ambiente previsto y los que ingresaron por el suyo), Registrar con retraso y, con el examen
En curso, Reportar incidencia y Registrar estudiante con beneficio, como un Auxiliar y solo para su ambiente (las
incidencias las revisa el docente; el reportante figura con su nombre y su rol). Cuando el examen pasa a FINALIZADO
pierde el acceso, también al seguimiento, aunque la cuenta siga vigente hasta su hora de vencimiento. No revisa
incidencias ni tiene acceso a ninguna otra sección.

Una cuenta habilitada con el control de ingreso ya abierto se agrega al estado operativo de Redis y opera sin
reabrir el control; al desactivarla o vencer, sale de ese estado. La fuente única es `config/sciem.php` (`access`, `capacidades`), espejada en
`frontend/src/features/auth/capabilities.ts`.

## Bitácora

`CREAR_AUXILIAR_TEMPORAL`, `REGENERAR_CLAVE_AUXILIAR_TEMPORAL`, `DESACTIVAR_AUXILIAR_TEMPORAL` y
`VENCER_AUXILIAR_TEMPORAL`. Los valores registrados son una lista blanca: sin contraseña, CI ni teléfono.

## Antes de desplegar

1. **Prefijo reservado.** `TMP` es el prefijo predeterminado y se puede configurar mediante
   `SCIEM_AUXILIAR_TEMPORAL_PREFIJO`. Antes de incorporar por primera vez la funcionalidad, compruebe con una
   consulta de solo lectura que ninguna cuenta existente use el prefijo configurado. Este ejemplo usa `TMP`:

   ```sql
   SELECT cod_sis FROM usuario WHERE upper(cod_sis) LIKE 'TMP%';
   ```

   En esa comprobación inicial se esperan cero filas. Si hay coincidencias, resuélvalas antes de incorporar la funcionalidad.
2. **Vencimiento automático.** La tarea `expire-temporary-assistants` registra su actividad en la bitácora con la cuenta
   de sistema (`sciem.usuario_prueba`, sembrada por `UserSeeder`), así que esa cuenta debe existir. Además, el
   planificador (`php artisan schedule:run` cada minuto, o `schedule:work`) debe estar corriendo; sin él las cuentas
   no se cierran por tarea (aunque el middleware sigue rechazándolas pasada la hora de vencimiento).
3. **Despliegue con Docker Compose.** El servicio de inicialización es `app-init` en el despliegue autónomo y
   `corvus-init` en el despliegue institucional de Webtis (`main`). Ambos ejecutan `php artisan migrate --force` y
   `php artisan db:seed --force`. `DatabaseSeeder` ya incluye `ActionSeeder`, `RoleSeeder` y `RolePermissionSeeder`,
   de modo que el servicio ya ejecuta esas cargas. Antes de desplegar en producción, el encargado debe hacer
   el respaldo y aplicar el flujo documentado en `deployment/docker/PRODUCCION.md`.

   En un despliegue que no use Compose, ejecutar migraciones y seeders una sola vez, en este orden: `php artisan migrate --force` y `php artisan db:seed --force`.

## Respuestas con credenciales

`POST /api/examenes/{examen}/auxiliares-temporales` y `.../{user}/regenerar-contrasenia` devuelven la contraseña
generada una sola vez, con `Cache-Control: private, no-store` y `Pragma: no-cache`.

En la pantalla de generación o regeneración, el docente puede compartir, copiar o descargar el mensaje
con las credenciales temporales y el enlace de ingreso.

## Datos de prueba

El seeder prepara escenarios ficticios con auxiliares temporales activos, desactivados o vencidos,
y una cuenta asociada a un examen cancelado.

Ejecuta este comando exclusivamente en una base local de QA, aislada y descartable, separada de la
base que usa PHPUnit.

```bash
php artisan db:seed --class="Database\Seeders\TestData\Sprint6QaSeeder"
```
