// Capturas del capítulo 6 (Docente) que no dependen de los exámenes de hoy, con Marcelo Quispe Vargas (10458).
// Solo abre pantallas y diálogos: no confirma nada, así que correrlo otra vez no cambia los datos.
// Datos del poblado: grupo 1 (CALCULO I, carrera 12, materia 1346), examen programado 53 y finalizado 39.
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { open, login, go as goNow, shot, run, settle } from './comun.mjs';

const DOCENTE = '10458';
const GROUP = 1;
// Grupo sin exámenes de hoy: la nómina y la edición se bloquean mientras un examen del grupo está en curso.
const FREE_GROUP = 3;
const SCHEDULED = 53;
const FINISHED = 39;
const { browser, page } = await open();
// La API limita las peticiones por minuto: una pausa entre pantallas evita «Too Many Attempts».
const go = async (p, path) => { await p.waitForTimeout(2500); await goNow(p, path); };
const dialog = () => page.locator('[role="dialog"], [role="alertdialog"]').last();
const close = async () => { await page.keyboard.press('Escape'); await page.waitForTimeout(400); };

// Nómina de ejemplo para la previsualización: dos códigos nuevos y una fila incompleta (datos inventados).
const ROSTER = join(process.env.TMPDIR ?? '/tmp', 'nomina-ejemplo.csv');
writeFileSync(ROSTER, 'Estudiante,Apellidos,Nombres,Carrera\n'
  + '202600901,ROJAS VILLARROEL,ANDREA SOFIA,\n202600902,MAMANI TERRAZAS,LUIS FERNANDO,\n202600903,,JORGE,\n');

await run([
  ['login', () => login(page, DOCENTE)],
  ['materias', async () => {
    await go(page, '/materias');
    await shot(page, 'docente/materias-01');
    await go(page, '/carreras/12/materias/1346/grupos');
    await shot(page, 'docente/materias-02');
  }],
  ['grupos', async () => {
    await go(page, '/mis-cursos');
    await shot(page, 'docente/grupos-01');
    await go(page, `/grupos/${GROUP}`);
    await shot(page, 'docente/grupos-02');
    await go(page, `/grupos/${FREE_GROUP}/editar`);
    await shot(page, 'docente/grupos-03');
    await go(page, `/grupos/${GROUP}/examenes`);
    await shot(page, 'docente/grupos-04');
  }],
  ['nomina', async () => {
    await go(page, `/cargar-nomina?grupo=${FREE_GROUP}`);
    await page.locator('input[type="file"]').first().setInputFiles(ROSTER);
    await page.waitForTimeout(800);
    const next = page.getByRole('button', { name: /Previsualizar|Continuar|Siguiente/ }).first();
    if (await next.count()) await next.click();
    await page.waitForTimeout(1500);
    await settle(page);
    await shot(page, 'docente/nomina-02', { max: 1300 });
  }],
  ['auxiliares', async () => {
    await go(page, '/mis-auxiliares');
    await shot(page, 'docente/auxiliares-01');
  }],
  ['registro previo', async () => {
    await go(page, `/registro-previo?grupo=${GROUP}`);
    await shot(page, 'docente/registro-01', { max: 1200 });
  }],
  ['examenes', async () => {
    await go(page, '/examenes/programados');
    await shot(page, 'docente/examenes-01');
    await go(page, '/examenes/nuevo');
    await shot(page, 'docente/examenes-02', { max: 1500 });
    await go(page, `/examenes/${SCHEDULED}`);
    await shot(page, 'docente/examenes-03', { max: 1200 });
    await go(page, '/examenes/editar');
    await shot(page, 'docente/examenes-04');
    await go(page, `/examenes/${SCHEDULED}/editar`);
    await shot(page, 'docente/examenes-05', { max: 1500 });
    await go(page, `/examenes/${SCHEDULED}`);
    await page.getByText('Cancelar examen', { exact: true }).first().click();
    await page.waitForTimeout(600);
    await shot(page, 'docente/examenes-06', { area: 'dialog' });
    await close();
  }],
  ['habilitados', async () => {
    await go(page, `/examenes/habilitados?examen=${SCHEDULED}`);
    await shot(page, 'docente/habilitados-01', { max: 1300 });
  }],
  ['distribucion', async () => {
    await go(page, `/examenes/distribucion?examen=${SCHEDULED}`);
    const propose = page.getByRole('button', { name: 'Distribuir por apellido' });
    if (await propose.isEnabled()) {
      await propose.click();
      await page.waitForTimeout(1200);
      await settle(page);
      await shot(page, 'docente/distribucion-02', { max: 1300 });
      const discard = page.getByRole('button', { name: 'Descartar cambios' });
      if (await discard.count()) await discard.click();
    }
  }],
  ['auxiliares del examen', async () => {
    await go(page, '/examenes/auxiliares');
    await shot(page, 'docente/aux-examen-01');
    await go(page, `/examenes/${SCHEDULED}/auxiliares`);
    await shot(page, 'docente/aux-examen-02', { max: 1500 });
    await page.getByRole('button', { name: 'Crear auxiliar temporal' }).first().click();
    await page.waitForTimeout(600);
    await shot(page, 'docente/aux-examen-03', { area: 'dialog' });
    await close();
  }],
  ['colaboradores', async () => {
    await go(page, '/colaboradores/invitar');
    await shot(page, 'docente/colaboradores-01', { max: 1200 });
    await go(page, '/invitaciones');
    await shot(page, 'docente/colaboradores-02');
  }],
  ['incidencias', async () => {
    await go(page, '/incidencias');
    // Clic directo: un aviso de horario puede tapar la lista.
    await page.locator('main button').filter({ hasText: 'Reportó' }).first().dispatchEvent('click');
    await page.waitForTimeout(1000);
    await settle(page);
    await shot(page, 'docente/incidencias-02', { max: 1300 });
  }],
  ['central', async () => {
    await go(page, '/central-riesgo');
    await shot(page, 'docente/central-01');
  }],
  ['rectificaciones', async () => {
    await go(page, '/solicitudes-rectificacion');
    await shot(page, 'docente/rectificaciones-01', { max: 1500 });
  }],
  ['historial', async () => {
    await go(page, '/historial');
    await shot(page, 'docente/historial-01');
    await go(page, `/historial/${FINISHED}`);
    await shot(page, 'docente/historial-02', { max: 1300 });
    await go(page, '/examenes/reportes');
    await shot(page, 'docente/reportes-01');
    await go(page, `/examenes/${FINISHED}/reporte-final`);
    await shot(page, 'docente/reportes-02', { max: 1500 });
  }],
]);

await browser.close();
