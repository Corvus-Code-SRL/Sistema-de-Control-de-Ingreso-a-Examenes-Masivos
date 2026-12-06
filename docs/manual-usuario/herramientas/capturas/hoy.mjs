// Exámenes de hoy del poblado demo y estudiantes para cada caso de las capturas, leídos de la base local (solo
// lectura). Los nombres de los exámenes son los de DemoTodaySeeder.
import { execFileSync } from 'node:child_process';

const sql = (query) => execFileSync('docker', ['exec', 'sciem-postgres-1', 'psql', '-U', 'postgres', '-d', 'sciem_db',
  '-tAF', '|', '-c', query], { encoding: 'utf8' }).trim();
const TODAY = "(now() at time zone 'America/La_Paz')::date";
const NAMES = { A: 'Segundo Parcial', B: 'Práctica Evaluada', C: 'Recuperatorio', D: 'Examen de Mesa' };

// Habilitado en el examen, todavía sin ingreso y, si se pide, con ese ambiente en la distribución.
const pending = (exam, room) => sql(`select e.cod_sis from grupo_examen ge
  join grupo_estudiante gs on gs.id_grupo = ge.id_grupo join estudiante e on e.id_estudiante = gs.id_estudiante
  ${room ? `join distribucion_ambiente d on d.id_examen = ge.id_examen and d.id_estudiante = e.id_estudiante
  join ambiente a on a.id_ambiente = d.id_ambiente and a.nro_aula = '${room}'` : ''}
  where ge.id_examen = ${exam} and not exists (select 1 from examen_estudiante x where x.id_examen = ${exam}
    and x.id_estudiante = e.id_estudiante and (x.estado_ingreso <> 'NO_INGRESO' or x.estado_habilitacion = 'NO_HABILITADO'))
  order by e.cod_sis`).split('\n').filter(Boolean);

export function todayExams() {
  const ids = {};
  for (const line of sql(`select nombre_examen, id_examen from examen where fecha = ${TODAY}`).split('\n')) {
    const [name, id] = line.split('|');
    for (const [key, value] of Object.entries(NAMES)) if (value === name) ids[key] = Number(id);
  }
  if (Object.keys(ids).length < 4) throw new Error('Faltan exámenes de hoy: corra sciem:poblar-demo --solo-hoy o --desde-ahora.');
  const groupOf = (exam) => sql(`select id_grupo from grupo_examen where id_examen = ${exam} limit 1`);
  return {
    ...ids,
    sis: {
      eligibleD: pending(ids.D)[0],
      // Ingresó al examen A: no pertenece a los grupos de C ni de D.
      outsider: sql(`select e.cod_sis from examen_estudiante x join estudiante e using (id_estudiante)
        where x.id_examen = ${ids.A} and x.estado_ingreso = 'INGRESO' and x.id_estudiante not in
        (select id_estudiante from grupo_estudiante where id_grupo = ${groupOf(ids.C)}) order by e.cod_sis limit 1`),
      // Habilitado en B y todavía sin ingreso: puede entrar con retraso.
      otherExam: sql(`select e.cod_sis from examen_estudiante x join estudiante e using (id_estudiante)
        where x.id_examen = ${ids.B} and x.estado_ingreso = 'NO_INGRESO' and x.estado_habilitacion = 'HABILITADO'
        limit 1`),
      pendingA690A: pending(ids.A, '690A'),
    },
  };
}
