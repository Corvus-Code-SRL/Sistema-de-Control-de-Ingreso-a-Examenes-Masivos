// Capturas de prueba-diseno.tex: una pantalla de escritorio y dos del control de ingreso en el celular.
// Usa el examen de hoy con control abierto (D, «Examen de Mesa»); SIS_OK está en su lista y SIS_NO no.
import { open, login, go, shot, run, MOBILE } from './comun.mjs';

const DOCENTE = '10458';
const [EXAM, SIS_OK, SIS_NO] = (process.env.PRUEBA ?? '80,202500421,202500345').split(',');

const desk = await open();
await run([
  ['escritorio', async () => {
    await login(desk.page, DOCENTE);
    await go(desk.page, '/examenes/programados');
    await shot(desk.page, 'prueba/escritorio-01');
  }],
]);
await desk.browser.close();

const phone = await open(MOBILE);
const verify = async (sis, name) => {
  await go(phone.page, `/examenes/${EXAM}/control-ingreso`);
  await phone.page.locator('#entry-sis').fill(sis);
  await phone.page.getByRole('button', { name: 'Verificar estudiante' }).click();
  await phone.page.waitForTimeout(1500);
  await phone.page.locator('#verify-heading').evaluate((el) => el.closest('section').nextElementSibling?.scrollIntoView({ block: 'center' }));
  await shot(phone.page, name, { area: null });
};
await run([
  ['login', () => login(phone.page, DOCENTE)],
  ['movil-01', () => verify(SIS_OK, 'prueba/movil-01')],
  ['movil-02', () => verify(SIS_NO, 'prueba/movil-02')],
]);
await phone.browser.close();
