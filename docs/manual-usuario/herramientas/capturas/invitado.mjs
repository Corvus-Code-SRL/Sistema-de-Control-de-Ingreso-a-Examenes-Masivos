// Capturas del capítulo 8 (Docente invitado), con Ximena Salazar Ríos (INV3262).
import { open, login, go, shot, run } from './comun.mjs';

const INVITADO = 'INV3262';
const { browser, page } = await open();

await run([
  ['login', () => login(page, INVITADO)],
  ['inicio', async () => {
    await go(page, '/materias');
    // Pantalla completa: el menú muestra las entradas que tiene el Docente invitado.
    await shot(page, 'invitado/inicio-01', { area: null });
  }],
]);

await browser.close();
