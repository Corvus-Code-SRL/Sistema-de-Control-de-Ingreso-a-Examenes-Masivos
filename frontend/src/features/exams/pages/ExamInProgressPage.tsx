import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { AppShell } from '@/components/layout/AppShell';
import { usePolling } from '@/hooks/usePolling';
import { ExceptionalMark } from '@/components/common/ExceptionalMark';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ApiError } from '@/lib/api-client';
import { normalizeSearch } from '@/lib/text';
import { throttleNotice, throttleWaitSeconds } from '@/lib/throttle';
import { EXAM_IN_PROGRESS_POLL_MS } from '../constants';
import { examInProgressService } from '../services/examInProgressService';
import type { ExamInProgressExtensions } from '../components/ExamInProgressExtensions';
import type {
  ExamInProgress,
  InProgressGroup,
  InProgressStudent,
} from '../types/examInProgress.types';
import {
  remainingExamSeconds,
  type ExamClockSync,
} from '../utils/examClock';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

type Filter = 'presentes' | 'retraso' | 'ausentes' | 'no_habilitados' | 'expulsados' | 'todos';

const CAMPUS_TIME_ZONE = 'America/La_Paz';

function clock(seconds: number): string {
  const hours = Math.floor(seconds / 3600);
  const minutes = Math.floor((seconds % 3600) / 60);
  const remainingSeconds = seconds % 60;

  return [hours, minutes, remainingSeconds]
    .map((value) => String(value).padStart(2, '0'))
    .join(':');
}

function localTime(value: string): string {
  return new Intl.DateTimeFormat('es-BO', {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
    timeZone: CAMPUS_TIME_ZONE,
  }).format(new Date(value));
}

/** Un no habilitado que no ingresó no cuenta como ausente: tiene su propio total. */
function isNotEnabled(student: InProgressStudent): boolean {
  return student.estado_ingreso === 'NO_INGRESO' && student.estado_habilitacion === 'NO_HABILITADO';
}

function isAbsent(student: InProgressStudent): boolean {
  return student.estado_ingreso === 'NO_INGRESO' && !isNotEnabled(student);
}

function entryLabel(student: InProgressStudent): string {
  if (student.expulsado_en) return `Expulsado · ${localTime(student.expulsado_en)}`;
  if (student.estado_ingreso === 'INGRESO') return 'A tiempo';
  if (student.estado_ingreso === 'CON_RETRASO') return 'Con retraso';
  return isNotEnabled(student) ? 'No habilitado' : 'Ausente';
}

interface ExamInProgressPageProps {
  extensions?: ExamInProgressExtensions;
}

export function ExamInProgressPage({ extensions }: ExamInProgressPageProps) {
  const { examId } = useParams<{ examId: string }>();
  const id = Number(examId);

  const [data, setData] = useState<ExamInProgress | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [retry, setRetry] = useState(0);
  const [monoNow, setMonoNow] = useState(() => performance.now());
  const [clockSync, setClockSync] = useState<ExamClockSync | null>(null);
  const [filter, setFilter] = useState<Filter>('presentes');
  const [search, setSearch] = useState('');

  useEffect(() => {
    const timer = window.setInterval(() => {
      setMonoNow(performance.now());
    }, 1000);

    return () => window.clearInterval(timer);
  }, []);

  const validId = Number.isInteger(id) && id > 0;

  useEffect(() => {
    if (!validId) {
      setError('Identificador de examen no válido.');
      setLoading(false);
    }
  }, [validId]);

  usePolling(async (signal) => {
    try {
      const result = await examInProgressService.get(id, signal);
      const serverNowMs = Date.parse(result.hora_servidor_en);

      if (!Number.isFinite(serverNowMs)) {
        throw new Error('El servidor no devolvió una hora válida.');
      }

      if (!signal.aborted) {
        const sampledMonoMs = performance.now();

        setClockSync({ serverNowMs, sampledMonoMs });
        setMonoNow(sampledMonoMs);
        setData(result);
        setError(null);
      }
    } catch (cause) {
      if (!signal.aborted && cause instanceof ApiError && cause.isTooManyRequests) {
        // La consulta sigue viva: el siguiente turno espera lo que pide el servidor.
        const seconds = throttleWaitSeconds(cause);
        setError(throttleNotice(seconds));
        return { retryAfterMs: Math.max(seconds * 1000, EXAM_IN_PROGRESS_POLL_MS) };
      }
      if (!signal.aborted) {
        setError(
          cause instanceof Error
            ? cause.message
            : 'No se pudo consultar el examen.'
        );
      }
    } finally {
      if (!signal.aborted) setLoading(false);
    }
  }, { intervalMs: EXAM_IN_PROGRESS_POLL_MS, enabled: validId, resetKey: `${id}:${retry}` });

  const remaining =
    data?.estado === 'EN_CURSO' && clockSync
      ? remainingExamSeconds(data.fin_programado_en, clockSync, monoNow)
      : 0;

  const filterOptions: { value: Filter; label: string; count: number }[] = [
    {
      value: 'presentes',
      label: 'Presentes',
      count: data?.totales.presentes ?? 0,
    },
    {
      value: 'retraso',
      label: 'Con retraso',
      count: data?.totales.con_retraso ?? 0,
    },
    {
      value: 'ausentes',
      label: 'Ausentes',
      count: data?.totales.ausentes ?? 0,
    },
    {
      value: 'no_habilitados',
      label: 'No habilitados',
      count: data?.totales.no_habilitados ?? 0,
    },
    {
      value: 'expulsados',
      label: 'Expulsados',
      count: data?.totales.expulsados ?? 0,
    },
    {
      value: 'todos',
      label: 'Todos',
      count: data?.totales.total ?? 0,
    },
  ];

  const query = normalizeSearch(search);

  const students = (data?.estudiantes ?? []).filter((student) => {
    const matchesStatus =
      filter === 'todos' ||
      (filter === 'expulsados' && !!student.expulsado_en) ||
      (filter === 'presentes' && !student.expulsado_en && student.estado_ingreso !== 'NO_INGRESO') ||
      (filter === 'retraso' && !student.expulsado_en && student.estado_ingreso === 'CON_RETRASO') ||
      (filter === 'ausentes' && !student.expulsado_en && isAbsent(student)) ||
      (filter === 'no_habilitados' && !student.expulsado_en && isNotEnabled(student));

    const matchesSearch = normalizeSearch([
      student.nombre_completo,
      student.cod_sis,
    ].join(' ')).includes(query);

    return matchesStatus && matchesSearch;
  });

  // HU-027: si quien invitó pidió la lista separada por grupo, la tabla se divide por grupo (con su docente).
  const groupSections = data?.lista_por_grupo && data.grupos && data.grupos.length > 0
    ? splitByGroup(students, data.grupos)
    : null;

  function renderStudentRow(student: InProgressStudent) {
    return (
      <TableRow
        key={student.id_estudiante}
        className="border-b last:border-0"
      >
        <TableCell className="px-3 py-3 whitespace-normal">{student.cod_sis}</TableCell>
        <TableCell className="px-3 py-3 whitespace-normal">
          {student.nombre_completo}
          {student.es_excepcional && <ExceptionalMark reason={student.motivo_excepcional} />}
        </TableCell>
        <TableCell className="px-3 py-3 whitespace-normal">{student.ambiente ?? '—'}</TableCell>
        <TableCell className="px-3 py-3 whitespace-normal">{student.hora_ingreso ?? '—'}</TableCell>
        <TableCell className="px-3 py-3 whitespace-normal">{entryLabel(student)}</TableCell>
        {extensions?.studentActions && data && (
          <TableCell className="px-3 py-3 whitespace-normal">
            {/* HU-042 y HU-057: acciones por estudiante */}
            {extensions.studentActions(student, data)}
          </TableCell>
        )}
      </TableRow>
    );
  }

  const emptyMessage = search.trim()
    ? 'No hay estudiantes que coincidan con la búsqueda.'
    : filter === 'presentes'
      ? 'Todavía no hay estudiantes presentes.'
      : filter === 'retraso'
        ? 'No hay estudiantes con retraso.'
        : filter === 'ausentes'
          ? 'No hay estudiantes ausentes.'
          : filter === 'no_habilitados'
            ? 'No hay estudiantes no habilitados.'
          : filter === 'expulsados'
            ? 'No hay estudiantes expulsados.'
            : 'No hay estudiantes registrados en la nómina.';

  return (
    <AppShell
      mobileTitle="Examen en curso"
      breadcrumbs={[{ label: 'Examen en curso' }]}
    >
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <Link
            to="/examenes/en-curso"
            className="text-sm text-muted-foreground hover:text-brand-deep"
          >
            Volver a exámenes
          </Link>
          <h1 className="sciem-h1 mt-1">Examen en curso</h1>
        </div>

        {error && (
          <Button
            variant="outline"
            onClick={() => setRetry((value) => value + 1)}
          >
            Reintentar
          </Button>
        )}
      </div>

      {loading && !data && (
        <p role="status" className="rounded-xl border bg-card p-5">
          Cargando examen…
        </p>
      )}

      {error && (
        <div
          role="alert"
          className="rounded-xl border border-warn-border bg-warn-soft p-4 text-sm"
        >
          {data
            ? `Datos sin actualizar: ${error}`
            : `No se pudo abrir el examen: ${error}`}
        </div>
      )}

      {data && (
        <div className="space-y-5">
          <section className="rounded-xl border bg-card p-5 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h2 className="text-xl font-semibold">{data.nombre_examen}</h2>
                <p className="text-sm text-muted-foreground">
                  {data.materia ?? 'Examen'}
                </p>
              </div>

              <div className="flex flex-wrap items-center gap-2">
                <Badge variant="brand">
                  {data.estado === 'FINALIZADO' ? 'Finalizado' : 'En curso'}
                </Badge>
                {/* HU-037 y HU-038-B: acciones del encabezado */}
                {extensions?.headerActions?.(data)}
              </div>
            </div>

            <div className="mt-5 grid gap-3 sm:grid-cols-2">
              <div className="rounded-lg bg-sunken p-4">
                <p className="text-sm text-muted-foreground">
                  Tiempo restante
                </p>
                <p
                  className="sciem-tnum mt-1 text-3xl font-semibold"
                  aria-label="Tiempo restante del examen"
                >
                  {data.estado === 'EN_CURSO' && !clockSync
                    ? 'Sincronizando…'
                    : clock(remaining)}
                </p>
                <p className="mt-2 text-xs text-muted-foreground">
                  Fin programado: {localTime(data.fin_programado_en)}
                </p>
              </div>

              <div className="rounded-lg bg-sunken p-4">
                <p className="text-sm text-muted-foreground">
                  Inicio programado
                </p>
                <p className="mt-1 text-lg font-semibold">
                  {localTime(data.inicio_programado)}
                </p>

                {data.ingreso_abierto_en && (
                  <p className="mt-2 text-sm text-muted-foreground">
                    Apertura del control: {localTime(data.ingreso_abierto_en)}
                  </p>
                )}

                {data.estado === 'EN_CURSO' && data.ingreso_abierto_en && !data.ingreso_ordinario_cerrado_en && (
                  <p className="mt-2 text-sm text-brand-deep">
                    Ingreso ordinario abierto
                  </p>
                )}

                {data.estado === 'FINALIZADO' && (
                  <p className="mt-2 text-sm">
                    {data.fin_automatico
                      ? 'Cierre automático'
                      : 'Examen finalizado'}
                  </p>
                )}
              </div>
            </div>

            {data.estado === 'EN_CURSO' && remaining === 0 && (
              <p
                role="status"
                className="mt-3 rounded-lg bg-warn-soft p-3 font-medium text-warn-fg"
              >
                Tiempo cumplido
              </p>
            )}

          </section>

          <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            {([
              ['A tiempo', data.totales.a_tiempo],
              ['Con retraso', data.totales.con_retraso],
              ['Ausentes', data.totales.ausentes],
              ['No habilitados', data.totales.no_habilitados],
              ['Expulsados', data.totales.expulsados ?? 0],
            ] as const).map(([label, value]) => (
              <div
                key={label}
                className="rounded-xl border bg-card p-4 shadow-sm"
              >
                <p className="text-sm text-muted-foreground">{label}</p>
                <p className="sciem-tnum text-3xl font-semibold">{value}</p>
              </div>
            ))}
          </section>

          <section className="rounded-xl border bg-card p-4 shadow-sm">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="font-semibold">Estudiantes</h3>
                <p className="text-xs text-muted-foreground">
                  {students.length} resultados ·{' '}
                  {data.rol_controlador === 'AUXILIAR'
                    ? 'Solo su ambiente'
                    : 'Todos los ambientes'}
                </p>
              </div>

              <Input
                aria-label="Buscar estudiante"
                className="w-full sm:w-56"
                placeholder="Nombre o SIS"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
              />
            </div>

            <ToggleGroup
              type="single"
              value={filter}
              // Siempre queda un filtro elegido: tocar el activo no lo desmarca.
              onValueChange={(value) => {
                const next = filterOptions.find((option) => option.value === value);
                if (next) setFilter(next.value);
              }}
              aria-label="Filtrar estudiantes por estado de ingreso"
              className="mb-4 flex max-w-full gap-2 overflow-x-auto pb-2"
            >
              {filterOptions.map((option) => (
                <ToggleGroupItem
                  key={option.value}
                  value={option.value}
                  className="rounded-lg border px-3 py-2 text-sm data-[state=off]:bg-background data-[state=off]:text-foreground data-[state=off]:hover:bg-muted data-[state=on]:border-brand-strong data-[state=on]:bg-brand-strong data-[state=on]:text-on-solid"
                >
                  {option.label}
                  <span className="ml-2 opacity-75">({option.count})</span>
                </ToggleGroupItem>
              ))}
            </ToggleGroup>

              <Table className="text-left">
                <TableHeader className="border-b text-muted-foreground">
                  <TableRow>
                    <TableHead className="px-3 py-3 h-auto whitespace-normal text-muted-foreground">Código SIS</TableHead>
                    <TableHead className="px-3 py-3 h-auto whitespace-normal text-muted-foreground">Estudiante</TableHead>
                    <TableHead className="px-3 py-3 h-auto whitespace-normal text-muted-foreground">Ambiente</TableHead>
                    <TableHead className="px-3 py-3 h-auto whitespace-normal text-muted-foreground">Hora ingreso</TableHead>
                    <TableHead className="px-3 py-3 h-auto whitespace-normal text-muted-foreground">Estado</TableHead>
                    {extensions?.studentActions && (
                      <TableHead className="px-3 py-3 h-auto whitespace-normal text-muted-foreground">Acciones</TableHead>
                    )}
                  </TableRow>
                </TableHeader>

                {groupSections ? (
                  // HU-027: lista separada por grupo, con su docente. Mismos estudiantes y filtros.
                  groupSections.map((section) => (
                    <TableBody key={section.key} aria-label={section.title}>
                      <TableRow className="border-b bg-muted/40">
                        <TableHead
                          scope="rowgroup"
                          colSpan={extensions?.studentActions ? 6 : 5}
                          className="px-3 py-2 text-xs font-semibold text-muted-foreground h-auto whitespace-normal"
                        >
                          {section.title} · {section.items.length}
                        </TableHead>
                      </TableRow>
                      {section.items.map(renderStudentRow)}
                    </TableBody>
                  ))
                ) : (
                  <TableBody>{students.map(renderStudentRow)}</TableBody>
                )}
              </Table>

            {students.length === 0 && (
              <p className="py-6 text-center text-sm text-muted-foreground">
                {emptyMessage}
              </p>
            )}
          </section>

          {/* HU-037, HU-042 y HU-057: paneles y notificaciones */}
          {extensions?.panels && (
            <section aria-label="Funciones adicionales del examen">
              {extensions.panels(data)}
            </section>
          )}
        </div>
      )}
    </AppShell>
  );
}

/** Reparte los estudiantes (ya filtrados) por grupo, en el orden de los grupos; omite los grupos vacíos. */
function splitByGroup(students: InProgressStudent[], groups: InProgressGroup[]) {
  const sections = groups
    .map((group) => ({
      key: String(group.id_grupo),
      title: `Grupo ${group.num_grupo}${group.docente ? ` · ${group.docente}` : ''}`,
      items: students.filter((student) => student.id_grupo === group.id_grupo),
    }))
    .filter((section) => section.items.length > 0);
  const known = new Set(groups.map((group) => group.id_grupo));
  const others = students.filter((student) => student.id_grupo == null || !known.has(student.id_grupo));
  if (others.length > 0) sections.push({ key: 'otros', title: 'Sin grupo', items: others });
  return sections;
}
