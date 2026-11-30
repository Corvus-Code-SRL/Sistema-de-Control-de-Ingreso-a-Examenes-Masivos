# Login (RNF-02): cambios respecto a `17-login.html`

El mockup [`17-login.html`](17-login.html) es el diseño original de la pantalla de acceso. Lo que sigue se
implementó distinto a propósito en `fix/RNF-02-correccion-login`. Donde haya diferencia, manda este documento.

| Diseño original | Hoy | Por qué |
|---|---|---|
| La ayuda del código muestra ejemplos (`10452 · 201800451 · ADM0001`) | «El mismo código con el que ingresa a los sistemas de la UMSS.»; en el celular, «Su código de los sistemas UMSS.» | Los ejemplos eran códigos de cuentas sembradas: en producción expondrían formatos de cuentas reales. |
| Correo de soporte fijo `soporte.sciem@umss.edu` | Sale de `VITE_SUPPORT_EMAIL` (hoy `corvuscodesrl@gmail.com`). Vacío: no hay enlaces de correo y se remite al Administrador de la facultad | Esa dirección no existe; el enlace abría un correo hacia nadie. |
| Enlace «¿Olvidó su contraseña?» bajo el botón | No existe. La única salida es el pie «¿Problemas para ingresar?» | SCIEM no tiene recuperación de contraseña: la restablece el Administrador. El enlace solo abría un correo, igual que el pie. |
| En el celular, el botón «Ingresar» va en una barra fija anclada sobre el teclado | El formulario va en una tarjeta y el botón dentro, justo bajo la contraseña. Berto saluda debajo de la tarjeta, solo en pantallas altas | La barra fija se veía como una tarjeta suelta. La tarjeta es compacta: con el teclado abierto el botón queda a la vista al desplazarse (los campos llevan `scroll-mb-32`). El título que se achica y las ayudas que se ocultan con el teclado abierto se mantienen. |
| L.10: «El token se guarda antes de pedir /yo» | El token no se guarda en el navegador: viaja en la cookie httpOnly `sciem_token` (ver `docs/api/autenticacion.md`). Solo se guarda un indicador de que hay sesión | Un token en `localStorage` lo puede leer cualquier script; en una cookie httpOnly, no. |
| — | «Cerrar sesión» pide confirmación (hoja inferior en el celular, diálogo centrado en escritorio) | El botón está en el menú que se recorre con el pulgar: un toque accidental sacaría al auxiliar del control de ingreso. |
| — | El autocompletado del navegador no cambia el color del campo (claro y oscuro) | Chrome pintaba solo el `<input>` y el campo quedaba en dos tonos. Ver `index.css`, «Autocompletado del navegador». |

Se mantiene todo lo demás del mockup: controles de 48 px en el celular y 40 px en escritorio, el ojo con área
táctil propia, los tres rechazos distinguibles por `motivo`, la cuenta regresiva del 429 y el orden de tabulación.
