// Capturas del capítulo 4 (Acceso al sistema) y del menú. Correr después de administrador.mjs: usa la cuenta con
// contraseña temporal que ese guion registra (figuras/.cuenta-temporal.json).
import { readFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { open, login, go, shot, run, settle, BASE, MANUAL, MOBILE } from './comun.mjs';

const DOCENTE = '10458';
const SIN_ROL = '10877';
const temp = join(MANUAL, 'figuras/.cuenta-temporal.json');

const desk = await open();
const { page } = desk;
const fillLogin = async (p, code, password) => {
  await p.goto(`${BASE}/login`);
  await settle(p);
  await p.getByPlaceholder('Su código institucional').fill(code);
  await p.getByPlaceholder('Su contraseña').fill(password);
  await p.locator('button[type="submit"]').click();
  await p.waitForTimeout(1500);
  await settle(p);
};

await run([
  ['login', async () => {
    await go(page, '/login');
    await shot(page, 'comun/acceso-01', { area: null });
  }],
  ['error de credenciales', async () => {
    await fillLogin(page, DOCENTE, 'incorrecta1');
    await shot(page, 'comun/acceso-03', { area: 'form' });
  }],
  ['cuenta sin rol', async () => {
    await fillLogin(page, SIN_ROL, (await import('./comun.mjs')).PASSWORD);
    await shot(page, 'comun/acceso-04', { area: null });
  }],
  ['contraseña temporal', async () => {
    if (!existsSync(temp)) throw new Error('falta figuras/.cuenta-temporal.json: corra antes administrador.mjs');
    const { code, password } = JSON.parse(readFileSync(temp, 'utf8'));
    const fresh = await open();
    await fillLogin(fresh.page, code, password);
    await fresh.page.waitForURL(/cambiar-contrasena/, { timeout: 10000 });
    await settle(fresh.page);
    await shot(fresh.page, 'comun/acceso-05', { area: null });
    await fresh.browser.close();
  }],
  ['menú del docente', async () => {
    const fresh = await open();
    await login(fresh.page, DOCENTE);
    await shot(fresh.page, 'comun/menu-01', { area: null });
    await fresh.page.locator('section[aria-label="Cuenta"]').getByRole('button', { name: 'Cerrar sesión' }).dispatchEvent('click');
    await fresh.page.waitForTimeout(600);
    await shot(fresh.page, 'comun/acceso-07', { area: 'dialog' });
    await fresh.browser.close();
  }],
]);
await desk.browser.close();

const phone = await open(MOBILE);
await run([
  ['login en el celular', async () => {
    await go(phone.page, '/login');
    await shot(phone.page, 'comun/acceso-02', { area: null });
  }],
  ['menú en el celular', async () => {
    await login(phone.page, DOCENTE);
    await phone.page.getByRole('button', { name: 'Abrir menú' }).click();
    await phone.page.waitForTimeout(700);
    await shot(phone.page, 'comun/menu-02', { area: null });
  }],
]);
await phone.browser.close();
