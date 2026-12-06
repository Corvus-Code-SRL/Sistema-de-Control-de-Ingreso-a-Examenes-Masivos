// Capturas del capítulo 5 (Administrador), con Verónica Rojas Aliaga (ADM6482915).
// Registra una cuenta de prueba nueva en cada corrida (código y correo distintos): su contraseña temporal queda en
// figuras/.cuenta-temporal.json para que comun.mjs capture el cambio de contraseña del primer ingreso.
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { open, login, go, shot, run, settle, MANUAL } from './comun.mjs';

const ADMIN = 'ADM6482915';
const { browser, page } = await open();
const stamp = String(Date.now()).slice(-5);
const NEW_CODE = `7${stamp}`;
const NEW_PASSWORD = `Temporal${stamp}`;
const dialog = () => page.locator('[role="dialog"], [role="alertdialog"]').last();

async function openAccount(name) {
  await go(page, '/cuentas/roles');
  await page.getByPlaceholder('Buscar por nombre o código').fill(name);
  await page.waitForTimeout(800);
  await page.getByRole('row', { name: new RegExp(name) }).getByRole('link').or(
    page.getByRole('row', { name: new RegExp(name) }).getByRole('button')).first().click();
  await settle(page);
}

await run([
  ['login', () => login(page, ADMIN)],
  ['panel', async () => {
    await go(page, '/cuentas/nueva');
    await shot(page, 'administrador/inicio-01', { area: null });
  }],
  ['registrar cuenta', async () => {
    await go(page, '/cuentas/nueva');
    await page.locator('#registro-cod-sis').fill(NEW_CODE);
    await page.waitForTimeout(1500);
    await shot(page, 'administrador/cuentas-01');
    await page.getByRole('button', { name: 'Siguiente' }).click();
    await page.locator('#registro-nombre').fill('Carla');
    await page.locator('#registro-paterno').fill('Montaño');
    await page.locator('#registro-materno').fill('Vargas');
    await page.locator('#registro-correo').fill(`carla.montano${stamp}@example.test`);
    await page.locator('#registro-contrasenia').fill(NEW_PASSWORD);
    await shot(page, 'administrador/cuentas-02');
    await page.getByRole('button', { name: 'Siguiente' }).click();
    await page.waitForTimeout(800);
    await page.getByRole('radio', { name: /^Docente\b/ }).first().click();
    await shot(page, 'administrador/cuentas-03');
    await page.getByRole('button', { name: 'Registrar cuenta' }).click();
    await page.waitForTimeout(1500);
    await settle(page);
    await shot(page, 'administrador/cuentas-04');
    writeFileSync(join(MANUAL, 'figuras/.cuenta-temporal.json'), JSON.stringify({ code: NEW_CODE, password: NEW_PASSWORD }));
  }],
  ['docente invitado', async () => {
    await go(page, '/cuentas/nueva');
    await page.getByRole('checkbox').first().click();
    await page.waitForTimeout(1500);
    await shot(page, 'administrador/cuentas-05');
  }],
  ['lista de roles', async () => {
    await go(page, '/cuentas/roles');
    await shot(page, 'administrador/roles-01');
  }],
  ['detalle con historial', async () => {
    await openAccount('Gonzalo Siles');
    await shot(page, 'administrador/roles-02');
  }],
  ['modal de cambio', async () => {
    await page.getByRole('button', { name: /Modificar rol|Cambiar rol|Asignar rol/ }).first().click();
    await page.waitForTimeout(600);
    await shot(page, 'administrador/roles-03', { area: 'dialog' });
    await dialog().getByRole('radio').filter({ hasNot: page.locator('[data-state="checked"]') }).first().click().catch(() => {});
    await dialog().getByRole('button', { name: 'Continuar' }).click();
    await page.waitForTimeout(600);
    await shot(page, 'administrador/roles-04', { area: 'dialog' });
    await dialog().getByRole('button', { name: 'Volver' }).click();
    await dialog().getByRole('button', { name: 'Cancelar' }).click();
  }],
  ['cuenta sin rol', async () => {
    await openAccount('Lucía Céspedes');
    await shot(page, 'administrador/roles-05');
  }],
  ['catálogo', async () => {
    await go(page, '/materias/catalogo');
    await shot(page, 'administrador/catalogo-01');
  }],
  ['asignaciones', async () => {
    await go(page, '/materias/asignaciones');
    await shot(page, 'administrador/catalogo-02');
  }],
  ['desvincular', async () => {
    await go(page, '/catalogo/desvincular-materia');
    await page.getByRole('combobox').first().click();
    await page.getByRole('option', { name: /Ingeniería de Sistemas/ }).first().click();
    await page.waitForTimeout(1500);
    await settle(page);
    await shot(page, 'administrador/catalogo-03');
    await page.getByRole('button', { name: 'Desvincular ALGEBRA II' }).click();
    await page.waitForTimeout(600);
    await shot(page, 'administrador/catalogo-04', { area: 'dialog' });
    await dialog().getByRole('button', { name: 'Cancelar' }).click();
  }],
  ['ambientes', async () => {
    await go(page, '/ambientes');
    await shot(page, 'administrador/ambientes-01');
  }],
  ['central de riesgo', async () => {
    await go(page, '/central-riesgo');
    await shot(page, 'administrador/central-01');
    await page.locator('main table a').first().click();
    await settle(page);
    await shot(page, 'administrador/central-02', { area: 'dialog', max: 1300 });
  }],
  ['rectificar: búsqueda', async () => {
    await go(page, '/rectificar-registro');
    await page.locator('#rectify-student-search').fill('202300158');
    await page.getByRole('button', { name: 'Buscar' }).click();
    await page.waitForTimeout(1500);
    await page.getByRole('list', { name: 'Estudiantes encontrados' }).getByRole('button').first().click().catch(() => {});
    await settle(page);
    await shot(page, 'administrador/rectificar-01');
  }],
  ['rectificar: ficha', async () => {
    await page.locator('main').getByRole('button', { name: /Rectificar|Revisar|Ver/ }).first().click();
    await page.locator('#rectify-reason').waitFor();
    await settle(page);
    await page.locator('#rectify-reason').fill('El reporte se aprobó por error: el estudiante presentó su carnet vigente.');
    await shot(page, 'administrador/rectificar-02', { max: 1300 });
  }],
  ['rectificar: aprobador inactivo', async () => {
    await go(page, '/rectificar-registro');
    await page.locator('#rectify-student-search').fill('202000145');
    await page.getByRole('button', { name: 'Buscar' }).click();
    await page.waitForTimeout(1500);
    await page.getByRole('list', { name: 'Estudiantes encontrados' }).getByRole('button').first().click().catch(() => {});
    await settle(page);
    await page.locator('main').getByRole('button', { name: /Rectificar|Revisar|Ver/ }).first().click();
    await page.locator('#rectify-reason').waitFor();
    await settle(page);
    await shot(page, 'administrador/rectificar-03', { max: 1300 });
  }],
  ['bitácora', async () => {
    await go(page, '/bitacora');
    await shot(page, 'administrador/bitacora-01');
    await page.locator('main table tbody tr').first().locator('a, button').first().click();
    await settle(page);
    await shot(page, 'administrador/bitacora-02', { area: 'dialog', max: 1300 });
  }],
  ['reporte de bitácora', async () => {
    await go(page, '/reportes/bitacora');
    await page.getByRole('button', { name: 'Generar reporte' }).click();
    await page.waitForTimeout(2500);
    await settle(page);
    await shot(page, 'administrador/reportes-01');
  }],
  ['intentos ajenos', async () => {
    await go(page, '/reportes/intentos');
    await page.waitForTimeout(1500);
    await shot(page, 'administrador/reportes-02');
  }],
]);
await browser.close();
