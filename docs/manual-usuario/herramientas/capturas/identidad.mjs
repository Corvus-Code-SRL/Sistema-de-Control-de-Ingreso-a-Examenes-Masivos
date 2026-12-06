// Capturas del apéndice A: la página pública de registro de identidad del estudiante, en el celular.
// La base guarda solo el SHA-256 del token del enlace, así que el guion le pone un token conocido a dos enlaces
// del poblado demo (base local): uno vigente (id 4, Óscar, 202300139) y uno vencido (id 3). Solo cambia
// token_hash; no envía nada ni registra la identidad.
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { open, go, shot, run, MOBILE } from './comun.mjs';

// El frontend acepta solo tokens de 43 caracteres (A-Z, a-z, 0-9, _ y -), como los que genera SCIEM.
const token = (text) => text.padEnd(43, '0');
const LINKS = { vigente: [4, token('manual-sciem-enlace-vigente-')], vencido: [3, token('manual-sciem-enlace-vencido-')] };
for (const [id, token] of Object.values(LINKS)) {
  const hash = createHash('sha256').update(token).digest('hex');
  execFileSync('docker', ['exec', 'sciem-postgres-1', 'psql', '-U', 'postgres', '-d', 'sciem_db', '-qc',
    `update enlace_registro_identidad set token_hash = '${hash}' where id_enlace = ${id}`]);
}

const { browser, page } = await open(MOBILE);

await run([
  ['formulario', async () => {
    await go(page, `/registro-identidad/${LINKS.vigente[1]}`);
    await shot(page, 'comun/identidad-01', { area: null });
  }],
  ['vencido', async () => {
    await go(page, `/registro-identidad/${LINKS.vencido[1]}`);
    await shot(page, 'comun/identidad-02', { area: null });
  }],
]);

await browser.close();
