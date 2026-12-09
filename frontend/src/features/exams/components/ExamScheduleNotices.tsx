import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { CalendarPlus, CircleStop, VolumeX } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Toast, type ToastProps } from '@/components/ui/toast'
import { useExamScheduleAudio } from '../hooks/useExamScheduleAudio'
import { useExamSchedules } from '../hooks/useExamSchedules'
import type { OfficialExamSchedule } from '../types/exams.types'
import { LATE_SOUND_MS } from '../utils/alarmWindows'
import { canManageExamSchedule, examSchedulePhase, formatScheduleTime } from '../utils/officialExamSchedule'
import { ExtendExamScheduleAction } from './ExtendExamScheduleAction'
import { FinishExamAction } from './FinishExamAction'

const RECENT_EVENT_MS = 120_000
type NoticePhase = Exclude<ReturnType<typeof examSchedulePhase>, 'running' | 'inactive'>
type Notice = { exam: OfficialExamSchedule; phase: NoticePhase; key: string; at: number; owner: boolean }

function buildNotice(exam: OfficialExamSchedule, now: number, owner: boolean): Notice | undefined {
  const phase = examSchedulePhase(exam, now)
  if (phase === 'running' || phase === 'inactive') return undefined
  const stamp = phase === 'closed' ? exam.fin_real_en
    : phase === 'extended' ? exam.ampliado_en
      : phase === 'pending-close' ? exam.plazo_cierre_automatico_en : exam.fin_efectivo_en
  const at = Date.parse(stamp ?? '')
  const type = phase === 'closed' ? exam.tipo_cierre : phase
  if (!type || !Number.isFinite(at) || !Number.isFinite(now)) return undefined
  if (phase !== 'scheduled-end' && phase !== 'extended-end' && now - at >= RECENT_EVENT_MS) return undefined
  return { exam, phase, at, key: `${exam.id_examen}/${type}/${at}`, owner }
}

function copyFor({ exam, phase, owner }: Notice) {
  const name = exam.nombre_examen
  const deadline = formatScheduleTime(exam.plazo_cierre_automatico_en, exam.inicio_programado)
  const end = formatScheduleTime(exam.fin_efectivo_en, exam.inicio_programado)
  switch (phase) {
    case 'closed':
      return exam.tipo_cierre === 'AUTOMATICO'
        ? { title: 'Examen finalizado automáticamente', body: `El examen ${name} ha sido finalizado automáticamente por el sistema.` }
        : { title: 'Examen finalizado', body: `El docente responsable ha finalizado el examen ${name}.` }
    case 'extended':
      return {
        title: 'Horario del examen ampliado',
        body: `El docente ha ampliado el horario del examen ${name} en ${exam.minutos_ampliacion} minutos. La nueva hora de finalización es ${end}.`,
      }
    case 'extended-end':
      return {
        title: 'Fin del horario ampliado',
        body: `El examen ${name} ha alcanzado su hora de finalización ampliada. ${owner
          ? `Puede finalizarlo manualmente o esperar su cierre automático a las ${deadline}.`
          : `Permanezca a la espera de que el docente finalice el examen o de que el sistema lo cierre automáticamente a las ${deadline}.`}`,
      }
    case 'pending-close':
      return { title: 'Pendiente de cierre automático', body: `El plazo terminó. El examen ${name} está pendiente de cierre automático.` }
    case 'scheduled-end':
      return {
        title: 'Fin del horario del examen',
        body: owner
          ? `${name}. El examen ha alcanzado su hora de finalización programada. Puede ampliar su duración o finalizarlo.`
          : `El examen ${name} ha alcanzado su hora de finalización programada. Permanezca a la espera de que el docente amplíe el horario o finalice el examen.`,
        detail: `Si no ${owner ? 'realiza' : 'se realiza'} ninguna de estas acciones, el examen se finalizará automáticamente a las ${deadline}.`,
      }
  }
}

function readSeen(storageKey: string): Set<string> {
  try { return new Set(JSON.parse(sessionStorage.getItem(storageKey) ?? '[]')) } catch { return new Set() }
}

/** Usa el mismo horario oficial para la cola de avisos, los formularios y la vista del propietario. */
export function ExamScheduleNotices() {
  const { action, audience, sessionScope, exams, now, reload, accept, setAction } = useExamSchedules()
  const storageKey = `sciem-exam-notices/${sessionScope}`
  const [seen, setSeen] = useState(() => readSeen(storageKey))
  const [blocked, setBlocked] = useState(false)
  const [toast, setToast] = useState<Omit<ToastProps, 'onClose'> | null>(null)
  const { playing, ready: audioReady, play, stop } = useExamScheduleAudio()
  const previousFocus = useRef<HTMLElement | null>(null)
  const closeToast = useCallback(() => setToast(null), [])
  const examToManage = exams.find((exam) => exam.id_examen === action?.examId)
  const canAct = action && examToManage && audience === 'teacher' && canManageExamSchedule(examToManage, now, action.kind)

  const next = exams.map((exam) => buildNotice(exam, now, audience === 'teacher' && exam.es_creador === true))
    .filter((event): event is Notice => Boolean(event && !seen.has(event.key)))
    .sort((first, second) => Number(now - first.at >= RECENT_EVENT_MS) - Number(now - second.at >= RECENT_EVENT_MS)
      || first.at - second.at || first.exam.id_examen - second.exam.id_examen)[0]

  useEffect(() => {
    if (action && !canAct) setAction(null)
  }, [action, canAct, setAction])

  // Esperar a que cierre un formulario de otra funcionalidad antes de mostrar un aviso.
  const hasNotice = Boolean(next)
  useLayoutEffect(() => {
    if (!hasNotice) return
    const selector = '[data-slot="dialog-content"][data-state="open"]:not([data-exam-schedule-dialog])'
    const update = () => setBlocked(Boolean(document.querySelector(selector)))
    update()
    const observer = new MutationObserver(update)
    observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-state'] })
    return () => observer.disconnect()
  }, [hasNotice])

  useEffect(() => {
    try { sessionStorage.setItem(storageKey, JSON.stringify([...seen].slice(-128))) } catch { /* Almacenamiento no disponible. */ }
  }, [seen, storageKey])

  function markSeen(key: string) {
    setSeen((current) => current.has(key) ? current : new Set([...current, key]))
  }

  const notice = !action && !blocked ? next : undefined
  const soundKey = notice && (notice.phase === 'scheduled-end' || notice.phase === 'extended-end'
    || (notice.phase === 'closed' && notice.exam.tipo_cierre === 'AUTOMATICO')) ? notice.key : undefined
  const canPlay = Boolean(soundKey && notice && now - notice.at <= LATE_SOUND_MS)
  const sounded = useRef<Set<string> | null>(null)
  const attempting = useRef(new Set<string>())

  useEffect(() => {
    return stop
  }, [soundKey, storageKey, stop])

  useEffect(() => {
    if (!soundKey || !canPlay) return

    const key = `${storageKey}/audio`
    const played = sounded.current ?? readSeen(key)

    sounded.current = played

    if (played.has(soundKey) || attempting.current.has(soundKey)) return

    attempting.current.add(soundKey)
    // Solo se marca si de verdad sonó: si el audio estaba bloqueado, se reintenta cuando quede activo.
    void Promise.resolve(play()).then((started) => {
      attempting.current.delete(soundKey)
      if (!started) return

      played.add(soundKey)

      try {
        sessionStorage.setItem(
          key,
          JSON.stringify([...played].slice(-128))
        )
      } catch {
        /* Almacenamiento no disponible. */
      }
    })
  }, [soundKey, canPlay, play, storageKey, audioReady])

  function finishAction(updated: OfficialExamSchedule, kind: 'finish' | 'extend') {
    const localEvent = buildNotice(updated, Date.parse(updated.hora_servidor_en ?? ''), false)
    if (localEvent) markSeen(localEvent.key)
    setToast(kind === 'finish'
      ? { title: 'Examen finalizado correctamente', description: updated.nombre_examen }
      : { title: 'Horario ampliado correctamente', description: `Nueva hora de finalización: ${formatScheduleTime(updated.fin_efectivo_en, updated.inicio_programado)}.` })
    setAction(null)
    accept(updated)
  }

  function restoreFocus(event: Event, target: HTMLElement | null) {
    event.preventDefault()
    if (target?.isConnected) target.focus()
    else document.getElementById('finish-exam-select')?.focus()
  }

  const copy = notice && copyFor(notice)
  const noticeId = notice?.exam.id_examen
  function dismissNotice() {
    if (!notice) return
    stop()
    markSeen(notice.key)
  }

  function openAction(kind: 'finish' | 'extend') {
    if (!notice || noticeId === undefined || !notice.owner || !canManageExamSchedule(notice.exam, now, kind)) return
    dismissNotice()
    setAction({ examId: noticeId, kind, trigger: previousFocus.current })
  }

  const actionProps = action && examToManage && {
    exam: examToManage,
    onClose: () => setAction(null),
    restoreFocus: (event: Event) => restoreFocus(event, action.trigger),
    onRefresh: reload,
  }

  return <>
    {toast && <Toast {...toast} onClose={closeToast} />}
    {canAct && actionProps && (action.kind === 'finish'
      ? <FinishExamAction key={action.examId} {...actionProps} onFinished={(exam) => finishAction(exam, 'finish')} />
      : <ExtendExamScheduleAction key={action.examId} {...actionProps} onExtended={(exam) => finishAction(exam, 'extend')} />)}
    {notice && copy && (
      <Dialog open onOpenChange={(open) => { if (!open) dismissNotice() }}>
        <DialogContent data-exam-schedule-dialog showCloseButton={false}
          className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-xl"
          onOpenAutoFocus={() => {
            previousFocus.current = document.activeElement instanceof HTMLElement ? document.activeElement : null
          }}
          onCloseAutoFocus={(event) => restoreFocus(event, previousFocus.current)}>
          <DialogHeader>
            <DialogTitle>{copy.title}</DialogTitle>
            <DialogDescription>{copy.body}</DialogDescription>
            {'detail' in copy && <p className="text-sm text-muted-foreground">{copy.detail}</p>}
          </DialogHeader>
          {playing && (
            <Button type="button" variant="outline" size="sm" className="justify-self-start" onClick={stop}>
              <VolumeX aria-hidden="true" /> Silenciar alerta
            </Button>
          )}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={dismissNotice}>
              {notice.phase === 'closed' || notice.phase === 'extended' ? 'Aceptar' : 'Cerrar'}
            </Button>
            {notice.owner && notice.phase === 'scheduled-end' && canManageExamSchedule(notice.exam, now, 'extend') && (
              <Button type="button" variant="outline" onClick={() => openAction('extend')}>
                <CalendarPlus aria-hidden="true" /> Ampliar tiempo
              </Button>
            )}
            {notice.owner && (notice.phase === 'scheduled-end' || notice.phase === 'extended-end')
              && canManageExamSchedule(notice.exam, now, 'finish') && (
              <Button type="button" variant="danger" onClick={() => openAction('finish')}>
                <CircleStop aria-hidden="true" /> Terminar examen
              </Button>
            )}
          </DialogFooter>
        </DialogContent>
      </Dialog>
    )}
  </>
}
