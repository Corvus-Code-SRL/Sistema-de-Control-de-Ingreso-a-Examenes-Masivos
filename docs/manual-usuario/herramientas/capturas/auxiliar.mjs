// Capturas del capítulo 7 (Auxiliar), con Daniela Huanca Mendoza (202100317).
// Por ahora solo «Mis exámenes»; el control, los retrasos, el examen en curso, las situaciones y las
// incidencias necesitan exámenes de hoy (sciem:poblar-demo --solo-hoy, de 08:00 a 18:00).
import { open, login, go, shot, run } from './comun.mjs';

const AUXILIAR = '202100317';
const { browser, page } = await open();

await run([
  ['login', () => login(page, AUXILIAR)],
  ['mis exámenes', async () => {
    await go(page, '/mis-examenes');
    await shot(page, 'auxiliar/examenes-01');
  }],
]);

await browser.close();
