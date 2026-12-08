// Funciones comunes de los guiones de captura del manual (un guion por rol).
// Requisitos: frontend en http://localhost:5173 (npm run dev), datos de sciem:poblar-demo, planificador detenido.
// Playwright no es dependencia del proyecto: se toma de PLAYWRIGHT_DIR (carpeta node_modules/playwright).
// Uso: PLAYWRIGHT_DIR=~/.npm/_npx/<id>/node_modules/playwright node herramientas/capturas/<rol>.mjs [filtro]
import { createRequire } from 'node:module';
import { readFileSync, mkdirSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_DIR ?? 'playwright');

const here = dirname(fileURLToPath(import.meta.url));
export const MANUAL = resolve(here, '../..');
const REPO = resolve(MANUAL, '../..');
export const BASE = process.env.SCIEM_URL ?? 'http://localhost:5173';
const FILTER = process.argv[2] ?? '';

// La contraseña demo vive solo en backend/.env (nunca en el repositorio).
export const PASSWORD = readFileSync(join(REPO, 'backend/.env'), 'utf8')
  .match(/^SCIEM_DEMO_PASSWORD=(.*)$/m)[1].trim().replace(/^["']|["']$/g, '');

// Cuentas que registra administrador.mjs para las capturas del alta y del acceso. Códigos fijos: el guion las
// reutiliza si ya existen. Su contraseña temporal se deriva de la demo, así no queda escrita en el repositorio.
const TEMPORARY = `${PASSWORD}-T1`;
export const CAPTURE_ACCOUNTS = {
  docente: { code: '77001', nombre: 'Carla', paterno: 'Montaño', materno: 'Vargas',
    correo: 'carla.montano@example.test', password: TEMPORARY },
  sinRol: { code: '77002', nombre: 'Rodrigo', paterno: 'Ferrufino', materno: 'Lazarte',
    correo: 'rodrigo.ferrufino@example.test', password: TEMPORARY },
};

export function credential(code) {
  const line = readFileSync(join(REPO, 'backend/storage/app/demo/credenciales.txt'), 'utf8')
    .split('\n').find((l) => l.includes(code));
  return line.split('/').pop().trim();
}

export const DESKTOP = { viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 };
export const MOBILE = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true };

export async function open(device = DESKTOP, colorScheme = 'light') {
  const browser = await chromium.launch();
  // La bitácora guarda el navegador de cada inicio de sesión: sin esto, las capturas mostrarían «HeadlessChrome».
  const major = browser.version().split('.')[0];
  const userAgent = device.isMobile
    ? `Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/${major}.0.0.0 Mobile Safari/537.36`
    : `Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/${major}.0.0.0 Safari/537.36`;
  const context = await browser.newContext({ ...device, userAgent, colorScheme, locale: 'es-BO', timezoneId: 'America/La_Paz' });
  const page = await context.newPage();
  return { browser, context, page };
}

export async function login(page, code, password = PASSWORD) {
  await page.goto(`${BASE}/login`);
  await page.getByPlaceholder('Su código institucional').fill(code);
  await page.getByPlaceholder('Su contraseña').fill(password);
  await page.locator('button[type="submit"]').click();
  await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 15000 });
  await settle(page);
}

// Sin animaciones; <main> se ajusta a su contenido (el recorte no deja blanco abajo). La tarjeta flotante del
// cronómetro se oculta salvo que la captura sea sobre ella: tapa el contenido de las demás pantallas.
const CALM = '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}'
  + 'main{flex:none!important}';
const NO_TIMER = 'aside[aria-label="Cronómetro del examen"],button[aria-label="Mostrar cronómetro"]{display:none!important}';
export let showTimer = false;
export function timer(visible) { showTimer = visible; }
// Los avisos de horario («Fin del horario del examen») abren un diálogo sobre cualquier pantalla del Docente:
// se cierran antes de capturar, salvo cuando la captura es sobre ellos.
export let keepNotices = false;
export function notices(keep) { keepNotices = keep; }

// Espera a que termine la red y aplica los estilos de captura.
export async function settle(page) {
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.addStyleTag({ content: CALM + (showTimer ? '' : NO_TIMER) });
  await page.waitForTimeout(400);
  for (let i = 0; !keepNotices && i < 5 && await page.locator('[data-exam-schedule-dialog]').count(); i++) {
    await page.keyboard.press('Escape');
    await page.waitForTimeout(300);
  }
}

export async function go(page, path) {
  await page.goto(`${BASE}${path}`);
  await settle(page);
}

// shot(page, 'administrador/cuentas-01', { area: 'main' | 'dialog' | selector | null, max, anchor }).
// Recorta al contenido útil: el <main> (sin menú lateral) por defecto, o solo el diálogo abierto. El manual
// muestra todas las capturas a la misma escala y nunca las reduce, así que el recorte decide el alto: max px
// CSS desde arriba (anchor 'top') o desde abajo ('bottom'). Pantallas: 560; diálogos y paneles, más angostos: 700.
const MAX_HEIGHT = 560;
const MAX_DIALOG = 700;
export async function shot(page, name, { area = 'main', fullPage = false, max, anchor = 'top' } = {}) {
  if (FILTER && !name.includes(FILTER)) return;
  const file = join(MANUAL, 'figuras', `${name}.png`);
  mkdirSync(dirname(file), { recursive: true });
  if (area === null) {
    const clip = max ? { x: 0, y: 0, width: page.viewportSize().width, height: max } : undefined;
    await page.screenshot({ path: file, fullPage, clip });
  } else {
    const selector = area === 'dialog' ? '[role="dialog"], [role="alertdialog"]' : area;
    const limit = max ?? (area === 'dialog' ? MAX_DIALOG : MAX_HEIGHT);
    await page.evaluate(() => window.scrollTo(0, 0));
    const box = await page.locator(selector).last().boundingBox();
    const height = Math.min(box.height, limit);
    const y = anchor === 'bottom' ? box.y + box.height - height : box.y;
    await page.screenshot({ path: file, clip: { ...box, y, height }, fullPage: true });
  }
  console.log(`  ${name}.png`);
}

// Corre cada paso aunque uno falle, y al final lista los que fallaron.
export async function run(steps) {
  const failed = [];
  for (const [label, fn] of steps) {
    try {
      await fn();
    } catch (error) {
      failed.push(label);
      console.error(`!! ${label}: ${error.message.split('\n')[0]}`);
    }
  }
  if (failed.length) {
    console.error(`Fallaron ${failed.length}: ${failed.join(', ')}`);
    process.exitCode = 1;
  }
}
