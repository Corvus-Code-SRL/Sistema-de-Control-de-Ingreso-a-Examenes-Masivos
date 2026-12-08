// Capturas del capítulo 6 que necesitan los exámenes de hoy (sciem:poblar-demo --solo-hoy o --desde-ahora), con
// Marcelo Quispe Vargas (10458). Solo abre pantallas y diálogos: no confirma nada.
// Exámenes de hoy: A Segundo Parcial (en curso, ingreso abierto), B Práctica Evaluada (en curso, ingreso ordinario
// cerrado, con solicitudes de retraso), C Recuperatorio (en curso, el más corto), D Examen de Mesa (control abierto).
// Uso: node docente-hoy.mjs            todo menos «Terminar examen»
//      node docente-hoy.mjs credenciales   crea un Auxiliar temporal en el examen A (se borra con el próximo poblado
//                                      de hoy) y captura el diálogo con sus credenciales y «Entregar las credenciales».
//      node docente-hoy.mjs terminar   solo la tarjeta de «Terminar examen» de C: entre su hora de fin y su cierre
//                                      automático (fin + 10 min), el único momento en que aparece «Ampliar tiempo».
import { open, login, go as goNow, shot, run, settle, MOBILE } from './comun.mjs';
import { todayExams } from './hoy.mjs';

const DOCENTE = '10458';
const ONLY_FINISH = process.argv[2] === 'terminar';
const ONLY_CREDENTIALS = process.argv[2] === 'credenciales';

const { A, B, C, D, sis } = todayExams();
const go = async (p, path) => { await p.waitForTimeout(2500); await goNow(p, path); };
// trigger: texto del selector cerrado, o un locator (los selectores de un diálogo, por su posición).
const pick = async (p, trigger, option) => {
  const button = typeof trigger === 'string' ? p.getByText(trigger, { exact: false }).first() : trigger;
  await button.click();
  await p.getByRole('option', { name: option }).first().click();
  await p.waitForTimeout(1200);
  await settle(p);
};

const { browser, page } = await open();
const steps = [['login', () => login(page, DOCENTE)]];

if (ONLY_CREDENTIALS) {
  steps.push(['credenciales', async () => {
    await go(page, `/examenes/${A}/auxiliares`);
    await page.getByRole('button', { name: 'Crear auxiliar temporal' }).first().click();
    await page.waitForTimeout(600);
    const dialog = page.getByRole('dialog');
    await dialog.locator('#tmp-nombre').fill('Rosa Elena');
    await dialog.locator('#tmp-apellidos').fill('Vargas Salinas');
    // CI distinto en cada corrida: dos temporales vigentes del mismo examen no pueden compartirlo.
    await dialog.locator('#tmp-ci').fill(String(7700000 + Math.floor(Math.random() * 99999)));
    await dialog.getByRole('combobox').first().click();
    await page.getByRole('option').first().click();
    await dialog.getByRole('button', { name: 'Crear auxiliar temporal' }).click();
    await page.getByText('Entregar las credenciales').first().waitFor({ timeout: 15000 });
    await settle(page);
    await shot(page, 'docente/credenciales-01', { area: 'dialog' });
  }]);
} else if (ONLY_FINISH) {
  steps.push(['terminar', async () => {
    await go(page, `/examenes/control?examen=${C}`);
    // Desde «Examen»: el selector, los datos y la tarjeta de la derecha con «Terminar examen» y «Ampliar tiempo».
    await shot(page, 'docente/terminar-01', { max: 470 });
    await page.getByRole('button', { name: 'Ampliar tiempo' }).first().click();
    await page.waitForTimeout(600);
    await page.getByRole('dialog').getByRole('combobox').first().click();
    await page.getByRole('option', { name: '30 minutos' }).click();
    await page.waitForTimeout(400);
    await shot(page, 'docente/terminar-02', { area: 'dialog' });
    await page.keyboard.press('Escape');
  }]);
} else {
  steps.push(
    ['control', async () => {
      await go(page, '/control-ingreso');
      await shot(page, 'docente/control-01', { max: 552 });
    }],
    ['control del examen', async () => {
      await go(page, `/examenes/control?examen=${A}`);
      await shot(page, 'docente/examen-control-01', { max: 700 });
      // El cronómetro, con «Ajustar tiempo» abierto: sumar o restar minutos.
      await page.getByRole('button', { name: 'Ajustar tiempo' }).click();
      await page.waitForTimeout(500);
      await page.getByLabel('Minutos a sumar o restar').fill('5');
      await settle(page);
      await shot(page, 'docente/examen-control-02', { area: 'section[aria-labelledby="exam-timer-title"]' });
    }],
    ['seguimiento', async () => {
      await go(page, `/examenes/${A}/seguimiento-ingreso`);
      await shot(page, 'docente/seguimiento-01', { max: 518 });
    }],
    ['situacion', async () => {
      await go(page, '/situacion-excepcional');
      await pick(page, 'Seleccione un examen', 'Segundo Parcial');
      await page.getByRole('button', { name: 'Registrar situación' }).nth(1).click();
      await page.waitForTimeout(800);
      await pick(page, 'Seleccione otro ambiente', /690B/);
      await page.getByRole('dialog').locator('textarea').first()
        .fill('El estudiante pidió cambiar de ambiente por falta de luz en su fila.');
      await shot(page, 'docente/situacion-01', { area: 'dialog' });
      await page.keyboard.press('Escape');
    }],
    ['incidencia', async () => {
      await go(page, '/reportar-incidencia');
      await pick(page, 'Seleccione un examen', 'Segundo Parcial');
      await page.getByRole('button', { name: 'Reportar', exact: true }).nth(1).click();
      await page.waitForTimeout(800);
      await pick(page, page.getByRole('dialog').getByRole('combobox').first(), 'Material no permitido');
      await page.getByRole('dialog').locator('textarea').first()
        .fill('Tenía un formulario impreso debajo de la hoja del examen.');
      await shot(page, 'docente/incidencia-01', { area: 'dialog', max: 820 });
      await page.keyboard.press('Escape');
    }],
    ['excepcional', async () => {
      await go(page, '/estudiante-excepcional');
      await pick(page, 'Elija un examen', 'Recuperatorio');
      await page.getByLabel('Código SIS').first().fill(sis.outsider);
      await page.getByRole('button', { name: 'Buscar' }).click();
      await page.waitForTimeout(1500);
      await pick(page, 'Elija una carrera', 'Ingeniería de Sistemas');
      await pick(page, 'Elija un ambiente', /690D/);
      await page.getByLabel('Motivo del registro excepcional').fill('Convalidación aprobada por la Dirección de Carrera.');
      await shot(page, 'docente/excepcional-01', { max: 555, anchor: 'bottom' }); // desde «Estudiante encontrado»
    }],
    ['retrasos', async () => {
      await go(page, `/examenes/${B}/retrasos`);
      await shot(page, 'docente/retrasos-01', { max: 466 });
      await page.getByLabel('Código SIS').first().fill(sis.otherExam);
      await page.getByRole('button', { name: 'Verificar estudiante' }).click();
      await page.waitForTimeout(1500);
      await settle(page);
      // Desde abajo: la ficha con «Ambiente de ingreso» y «Registrar con retraso».
      // shortcut: el manual usa solo la ficha de la derecha (recortada a mano: x 575-972, y 77-602 px CSS de esta
      // captura); al recapturar, recortar igual o pasar el selector de la ficha en area.
      await shot(page, 'docente/retrasos-02', { max: 640, anchor: 'bottom' });
    }],
  );
}

await run(steps);
await browser.close();

if (!ONLY_FINISH && !ONLY_CREDENTIALS) {
  // La ficha en la puerta, en el celular, en el examen D (control abierto antes del inicio).
  const mobile = await open(MOBILE);
  const verify = async (code) => {
    await go(mobile.page, `/examenes/${D}/control-ingreso`);
    await mobile.page.getByLabel('Código SIS').first().fill(code);
    await mobile.page.getByRole('button', { name: 'Verificar estudiante' }).click();
    await mobile.page.waitForTimeout(1500);
    await settle(mobile.page);
  };
  await run([
    ['login celular', () => login(mobile.page, DOCENTE)],
    ['autorizado', async () => { await verify(sis.eligibleD); await shot(mobile.page, 'docente/control-02', { area: null }); }],
    ['no autorizado', async () => { await verify(sis.outsider); await shot(mobile.page, 'docente/control-03', { area: null }); }],
  ]);
  await mobile.browser.close();
}
