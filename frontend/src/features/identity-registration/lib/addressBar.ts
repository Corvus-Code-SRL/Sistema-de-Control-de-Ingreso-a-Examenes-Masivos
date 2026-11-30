/**
 * Quita el token del enlace de la barra de direcciones (HU-069). El token es el permiso de una sola vez del
 * estudiante: no debe quedar a la vista, en el historial al copiar la dirección ni en una captura de pantalla.
 *
 * Solo reemplaza la entrada actual del historial (`replaceState`): la página ya leyó el token y lo conserva en
 * memoria para sus peticiones. Descarta también la consulta y el fragmento. Si la dirección no termina en el
 * token, no hace nada.
 */
export function hideTokenFromAddressBar(token: string): void {
  const suffix = `/${token}`
  const { pathname } = window.location

  if (token === '' || !pathname.endsWith(suffix)) return

  window.history.replaceState(window.history.state, '', pathname.slice(0, -suffix.length) || '/')
}
