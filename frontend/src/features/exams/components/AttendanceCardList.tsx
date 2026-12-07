import type { ReactNode } from 'react'
import { ExceptionalMark } from '@/components/common/ExceptionalMark'
import { Badge } from '@/components/ui/badge'
import type { ExamAttendanceStudent } from '../types/examAttendance.types'
import { ELIGIBILITY, ENTRY_STATUS, ROOM_ORIGIN } from '../utils/attendanceLabels'

/** Nómina del seguimiento en móvil: una tarjeta por estudiante con los mismos datos que la tabla. */
export function AttendanceCardList({ students, label }: { students: ExamAttendanceStudent[]; label?: string }) {
  return (
    <ul aria-label={label ? `Estudiantes ${label}` : 'Estudiantes del examen'} className="space-y-3 md:hidden">
      {students.map((student) => (
        <li key={student.id_estudiante} className="min-w-0 space-y-3 rounded-lg border border-border bg-card p-3">
          <div className="flex items-start justify-between gap-3">
            <div className="min-w-0">
              <p className="font-medium wrap-anywhere">{student.nombre_completo}</p>
              {student.es_excepcional && <ExceptionalMark />}
              <p className="sciem-tnum text-sm text-muted-foreground">{student.cod_sis}</p>
            </div>
            <div className="flex shrink-0 flex-col items-end gap-1">
              <Badge variant="outline" className={ENTRY_STATUS[student.estado_ingreso].tone}>
                {ENTRY_STATUS[student.estado_ingreso].label}
              </Badge>
              {student.expulsado_en && <Badge variant="outline">Expulsado</Badge>}
            </div>
          </div>

          <dl className="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
            <Field label="Grupo">{student.grupo.num_grupo}</Field>
            <Field label="Hora de ingreso"><span className="sciem-tnum">{student.hora_ingreso ?? '—'}</span></Field>
            <Field label="Ambiente">
              {student.ambiente ?? 'Sin ambiente asignado'}
              {student.origen_ambiente && (
                <span className="block text-xs text-muted-foreground">{ROOM_ORIGIN[student.origen_ambiente]}</span>
              )}
            </Field>
            <Field label="Habilitación">
              <Badge variant="outline" className={ELIGIBILITY[student.estado_habilitacion].tone}>
                {ELIGIBILITY[student.estado_habilitacion].label}
              </Badge>
            </Field>
            <Field label="Carrera" wide>{student.carrera?.nombre ?? '—'}</Field>
          </dl>
        </li>
      ))}
    </ul>
  )
}

function Field({ label, wide, children }: { label: string; wide?: boolean; children: ReactNode }) {
  return (
    <div className={wide ? 'col-span-2 min-w-0' : 'min-w-0'}>
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className="wrap-anywhere">{children}</dd>
    </div>
  )
}
