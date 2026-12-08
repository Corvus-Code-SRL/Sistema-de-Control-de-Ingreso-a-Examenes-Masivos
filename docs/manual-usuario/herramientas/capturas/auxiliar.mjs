// Capturas del capítulo 7 (Auxiliar), con Daniela Huanca Mendoza (202100317), que controla el 690A del examen A
// de hoy (sciem:poblar-demo --solo-hoy o --desde-ahora). Todo en el celular, salvo «Mis exámenes».
// Para la solicitud de retraso, el guion entra también como el Docente (10458) y hace lo que haría él: cierra el
// ingreso ordinario del examen A y autoriza la solicitud. Esas dos acciones sí quedan registradas.
import { open, login, go as goNow, shot, run, settle, MOBILE } from './comun.mjs';
import { todayExams } from './hoy.mjs';

const AUXILIAR = '202100317';
const DOCENTE = '10458';
const { A, sis } = todayExams();
const [entering, rejected, late] = sis.pendingA690A;
const FILTER = process.argv[2] ?? '';
const go = async (p, path) => { await p.waitForTimeout(2500); await goNow(p, path); };
// trigger: texto del selector cerrado, o un locator (los selectores de un diálogo, por su posición).
const pick = async (p, trigger, option) => {
  // La lista de exámenes del Auxiliar puede tardar en cargar.
  const button = typeof trigger === 'string' ? p.getByText(trigger, { exact: false }).first() : trigger;
  await button.click({ timeout: 60000 });
  await p.getByRole('option', { name: option }).first().click();
  await p.waitForTimeout(1200);
  await settle(p);
};
const verify = async (p, path, code) => {
  await go(p, path);
  await p.getByLabel('Código SIS').first().fill(code);
  await p.getByRole('button', { name: 'Verificar estudiante' }).click();
  await p.waitForTimeout(1500);
  await settle(p);
};

const desktop = await open();
const { browser, page } = await open(MOBILE);
const teacher = await open();

await run([
  ['login', async () => { await login(desktop.page, AUXILIAR); await login(page, AUXILIAR); }],
  ['mis exámenes', async () => {
    await go(desktop.page, '/mis-examenes');
    await shot(desktop.page, 'auxiliar/examenes-01');
  }],
  ['control', async () => {
    if (FILTER && !FILTER.includes('control')) return;
    await verify(page, `/examenes/${A}/control-ingreso`, entering);
    await shot(page, 'auxiliar/control-01', { area: null });
    await verify(page, `/examenes/${A}/control-ingreso`, rejected);
    await page.getByRole('button', { name: 'Rechazar', exact: true }).click();
    await page.waitForTimeout(800);
    await page.getByRole('dialog').getByText('Documento no válido').first().click().catch(() => {});
    await page.waitForTimeout(400);
    await shot(page, 'auxiliar/control-02', { area: null });
    await page.keyboard.press('Escape');
  }],
  ['control del examen', async () => {
    if (FILTER && !FILTER.includes('control')) return;
    await go(page, `/examenes/control?examen=${A}`);
    await shot(page, 'auxiliar/examen-control-01', { area: null });
    // Desde la tarjeta «Ingreso» hasta el cronómetro. La página es corta: se le agrega espacio al pie (queda en
    // blanco bajo el cronómetro) para que la tarjeta pueda subir hasta la barra superior.
    await page.addStyleTag({ content: 'main{padding-bottom:420px!important}' });
    await page.evaluate(() => {
      const card = document.getElementById('exam-totals-title').closest('section').parentElement;
      window.scrollBy(0, card.getBoundingClientRect().top - 52);
    });
    await settle(page);
    await shot(page, 'auxiliar/examen-control-02', { area: null });
  }],
  ['situacion', async () => {
    await go(page, '/situacion-excepcional');
    await pick(page, 'Seleccione un examen', 'Segundo Parcial');
    await page.getByRole('button', { name: 'Registrar situación' }).nth(1).click();
    await page.waitForTimeout(800);
    await pick(page, page.getByRole('dialog').getByRole('combobox').first(), 'Problema de identificación');
    await page.getByRole('dialog').locator('textarea').first()
      .fill('La foto del carnet no se parece al estudiante; se pidió un segundo documento.');
    await shot(page, 'auxiliar/situacion-01', { area: null });
    await page.keyboard.press('Escape');
  }],
  ['incidencia', async () => {
    await go(page, '/reportar-incidencia');
    // Con un solo examen en curso, la pantalla ya lo trae elegido.
    await page.getByText('Cargando exámenes').waitFor({ state: 'detached', timeout: 60000 }).catch(() => {});
    if (await page.getByText('Seleccione un examen').count()) await pick(page, 'Seleccione un examen', 'Segundo Parcial');
    await page.getByRole('button', { name: 'Reportar', exact: true }).nth(2).click();
    await page.waitForTimeout(800);
    await pick(page, page.getByRole('dialog').getByRole('combobox').first(), 'Copia en examen');
    await page.getByRole('dialog').locator('textarea').first()
      .fill('Copiaba las respuestas de la hoja de su compañero de al lado.');
    await shot(page, 'auxiliar/incidencia-01', { area: null });
    await page.keyboard.press('Escape');
  }],
  ['retraso', async () => {
    // Cierra el ingreso ordinario y crea una solicitud: solo sin filtro o con el filtro «retrasos».
    if (FILTER && !FILTER.includes('retrasos')) return;
    await login(teacher.page, DOCENTE);
    await go(teacher.page, `/examenes/${A}/control-ingreso`);
    if (await teacher.page.getByRole('button', { name: 'Cerrar ingreso ordinario' }).count()) {
      await teacher.page.getByRole('button', { name: 'Cerrar ingreso ordinario' }).first().click();
      await teacher.page.waitForTimeout(600);
      await teacher.page.getByRole('alertdialog').or(teacher.page.getByRole('dialog'))
        .getByRole('button', { name: 'Cerrar ingreso ordinario' }).click();
      await teacher.page.waitForTimeout(1500);
    }
    await verify(page, `/examenes/${A}/retrasos`, late);
    await page.getByRole('button', { name: /^Enviar solicitud/ }).first().click();
    await page.waitForTimeout(1500);
    await settle(page);
    await shot(page, 'auxiliar/retrasos-01', { area: null });
    await go(teacher.page, `/examenes/${A}/retrasos`);
    await teacher.page.getByRole('button', { name: 'Autorizar' }).first().click();
    await teacher.page.waitForTimeout(800);
    const confirm = teacher.page.getByRole('dialog').getByRole('button', { name: /Autorizar/ });
    if (await confirm.count()) await confirm.first().click();
    // La pantalla del Auxiliar consulta la respuesta cada pocos segundos.
    await page.getByText('Ingreso autorizado').first().waitFor({ timeout: 30000 });
    await settle(page);
    await shot(page, 'auxiliar/retrasos-02', { area: null });
  }],
]);

await Promise.all([browser.close(), desktop.browser.close(), teacher.browser.close()]);
