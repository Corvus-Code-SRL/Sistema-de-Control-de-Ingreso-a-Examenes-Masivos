// Capturas del capítulo 5 (Administrador), con Verónica Rojas Aliaga (ADM6482915).
// Registra las dos cuentas de captura de comun.mjs (CAPTURE_ACCOUNTS) solo si no existen: correr el guion otra
// vez no crea cuentas nuevas. Si ya existen, conserva las capturas del registro que ya están en figuras/.
import { open, login, go, shot, run, settle, CAPTURE_ACCOUNTS } from './comun.mjs';

const ADMIN = 'ADM6482915';
const { browser, page } = await open();
const dialog = () => page.locator('[role="dialog"], [role="alertdialog"]').last();

// Escribe el código y devuelve false si la cuenta ya existe («Ver la cuenta existente»).
async function startRegistration(code) {
  await go(page, '/cuentas/nueva');
  await page.locator('#registro-cod-sis').fill(code);
  await page.waitForTimeout(1500);
  return !(await page.getByText('Ver la cuenta existente').count());
}

async function fillPersonal(account) {
  await page.getByRole('button', { name: 'Siguiente' }).click();
  await page.locator('#registro-nombre').fill(account.nombre);
  await page.locator('#registro-paterno').fill(account.paterno);
  await page.locator('#registro-materno').fill(account.materno);
  await page.locator('#registro-correo').fill(account.correo);
  await page.locator('#registro-contrasenia').fill(account.password);
}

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
    const account = CAPTURE_ACCOUNTS.docente;
    if (!(await startRegistration(account.code))) {
      console.log(`  (la cuenta ${account.code} ya existe: se conservan cuentas-01 a cuentas-04)`);
      return;
    }
    await shot(page, 'administrador/cuentas-01');
    await fillPersonal(account);
    await shot(page, 'administrador/cuentas-02');
    await page.getByRole('button', { name: 'Siguiente' }).click();
    await page.waitForTimeout(800);
    await page.getByRole('radio', { name: /^Docente\b/ }).first().click();
    await shot(page, 'administrador/cuentas-03');
    await page.getByRole('button', { name: 'Registrar cuenta' }).click();
    await page.waitForTimeout(1500);
    await settle(page);
    await shot(page, 'administrador/cuentas-04');
  }],
  ['registrar cuenta sin rol', async () => {
    const account = CAPTURE_ACCOUNTS.sinRol;
    if (!(await startRegistration(account.code))) return;
    await fillPersonal(account);
    await page.getByRole('button', { name: 'Siguiente' }).click();
    await page.waitForTimeout(800);
    await page.getByRole('button', { name: 'Continuar sin rol' }).click();
    await page.waitForTimeout(1500);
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
  ['deshabilitar cuenta', async () => {
    // Solo abre la confirmación y la cancela: la cuenta sigue activa.
    await go(page, '/cuentas/roles');
    await page.locator('main tr').filter({ hasText: 'Joel Apaza' }).getByRole('button', { name: 'Deshabilitar' }).click();
    await page.waitForTimeout(600);
    await shot(page, 'administrador/roles-06', { area: 'dialog' });
    await page.keyboard.press('Escape');
  }],
  ['restablecer contraseña', async () => {
    // Confirma de verdad sobre Lucía Céspedes (sin rol, ningún guion inicia sesión con ella) para mostrar la clave.
    await go(page, '/cuentas/contrasenas');
    await shot(page, 'administrador/contrasenas-01');
    await page.locator('main tr').filter({ hasText: 'Lucía Céspedes' }).getByRole('button', { name: /Restablecer contraseña/ }).click();
    await page.waitForTimeout(600);
    await shot(page, 'administrador/contrasenas-02', { area: 'dialog' });
    if (!process.argv[2]?.includes('contrasenas')) { await page.keyboard.press('Escape'); return; }
    await dialog().getByRole('button', { name: 'Restablecer contraseña' }).click();
    await page.getByRole('dialog').getByText('Contraseña restablecida').waitFor();
    await page.waitForTimeout(400);
    await shot(page, 'administrador/contrasenas-03', { area: 'dialog' });
    await page.getByRole('button', { name: 'Listo' }).click();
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
    await shot(page, 'administrador/central-02', { area: 'dialog' });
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
    await shot(page, 'administrador/rectificar-02', { anchor: 'bottom' });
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
    await shot(page, 'administrador/rectificar-03', { anchor: 'bottom' });
  }],
  ['bitácora', async () => {
    await go(page, '/bitacora');
    await shot(page, 'administrador/bitacora-01');
    await page.locator('main table tbody tr').first().locator('a, button').first().click();
    await settle(page);
    await shot(page, 'administrador/bitacora-02', { area: 'dialog' });
  }],
  ['reporte de bitácora', async () => {
    await go(page, '/reportes/bitacora');
    await page.getByRole('button', { name: 'Generar reporte' }).click();
    await page.waitForTimeout(2500);
    await settle(page);
    await shot(page, 'administrador/reportes-01');
  }],
  ['reporte de incidencias', async () => {
    await go(page, '/reportes/incidencias');
    await page.waitForTimeout(1500);
    await settle(page);
    await shot(page, 'administrador/reportes-02', { max: 700 });
  }],
]);
await browser.close();
