// Capturas de la sección «Modo oscuro» (cap. 10): SCIEM sigue el tema del sistema operativo.
import { open, login, go, shot, run, MOBILE } from './comun.mjs';

const DOCENTE = '10458';
const desktop = await open(undefined, 'dark');
const mobile = await open(MOBILE, 'dark');

await run([
  ['inicio de sesión en el celular', async () => {
    await go(mobile.page, '/');
    await shot(mobile.page, 'comun/oscuro-01', { area: null });
  }],
  ['programados', async () => {
    await login(desktop.page, DOCENTE);
    await go(desktop.page, '/examenes/programados');
    await shot(desktop.page, 'comun/oscuro-02', { area: null, max: 482 }); // hasta debajo de la tabla
  }],
  ['menú en el celular', async () => {
    await login(mobile.page, DOCENTE);
    await go(mobile.page, '/materias');
    await mobile.page.getByRole('button', { name: 'Abrir menú' }).click();
    await mobile.page.waitForTimeout(600);
    await shot(mobile.page, 'comun/oscuro-03', { area: null });
  }],
]);

await desktop.browser.close();
await mobile.browser.close();
