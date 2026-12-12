import type { ReactNode } from 'react'
import { Lock } from 'lucide-react'
import { Card } from '@/components/ui/card'
import type { RectifiableRecordDetail } from '../types/riskRectification.types'
import { formatDate, formatDayMonthTime, formatPlainDate, formatTime } from '../utils/format'
import { EvidenceLinks } from './EvidenceLink'
import { FaultTypeBadge } from './FaultTypeBadge'

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="space-y-0.5">
      <dt className="sciem-overline text-muted-foreground">{label}</dt>
      <dd className="text-sm text-foreground">{children}</dd>
    </div>
  )
}

/**
 * Toda la información del registro que se va a rectificar, de solo lectura y a lo largo de la pantalla, para
 * que el administrador revise antes de decidir. No es el formulario de reporte de incidencias: no se edita nada.
 */
export function RectifyRecordCard({ record }: { record: RectifiableRecordDetail }) {
  const { estudiante, examen, ambiente, reportante, aprobador } = record

  return (
    <Card className="space-y-5 p-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="sciem-h3">Registro de la Central de Riesgo</h2>
          <p className="flex items-start gap-1.5 text-sm text-muted-foreground">
            <Lock className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            Solo lectura: revise el registro antes de rectificarlo
          </p>
        </div>
        <FaultTypeBadge name={record.tipo_falta.nombre} />
      </div>

      <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
        <Field label="Estudiante">{estudiante.nombre_completo}</Field>
        <Field label="Código SIS">
          <span className="sciem-tnum">{estudiante.cod_sis}</span>
        </Field>
        <Field label="Examen">{examen.nombre}</Field>
        <Field label="Materia">{examen.materia ?? 'Sin materia'}</Field>
        <Field label="Fecha del examen">{formatPlainDate(examen.fecha)}</Field>
        <Field label="Fecha y hora del hecho">
          {formatDate(record.hecho.fecha_hora)} · {formatTime(record.hecho.fecha_hora)}
        </Field>
        {ambiente !== null && (
          <Field label="Aula">{ambiente.nro_aula ? `Aula ${ambiente.nro_aula}` : 'Aula sin número'}</Field>
        )}
        <Field label="Tipo de falta">{record.tipo_falta.nombre}</Field>
        <Field label="Reportó">
          {reportante.nombre_completo} · {formatDayMonthTime(reportante.fecha)}
        </Field>
        <Field label="Aprobó">
          {aprobador === null ? (
            <span className="text-muted-foreground">Sin dato</span>
          ) : (
            <>
              {aprobador.nombre_completo} · {formatDayMonthTime(aprobador.fecha)}
            </>
          )}
        </Field>
        <Field label="Ingresó a la Central">{formatDate(record.fecha_registro)}</Field>
      </dl>

      <dl className="space-y-4">
        <Field label="Descripción">
          <span className="whitespace-pre-line break-words">
            {record.descripcion ?? <span className="text-muted-foreground">Sin descripción</span>}
          </span>
        </Field>

        <Field label="Evidencia">
          {record.evidencia === null ? (
            <span className="text-muted-foreground">Sin evidencia</span>
          ) : (
            <EvidenceLinks id={record.id_cr_estudiante} evidence={record.evidencia} files={record.evidencias} />
          )}
        </Field>
      </dl>
    </Card>
  )
}
