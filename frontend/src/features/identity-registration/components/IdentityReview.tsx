import type { ReactNode } from 'react'
import type { IdentityLinkStudent } from '../types/identityRegistration.types'

interface IdentityReviewProps {
  title: string
  description?: string
  student: IdentityLinkStudent
  period: string | null
  ci: string
  /** Dirección local (blob:) de la foto; sin ella se indica que no se muestra. */
  photoUrl: string | null
  /** Fecha y hora del envío, cuando ya se guardó. */
  sentAt?: string
  children?: ReactNode
}

/**
 * Datos del registro en solo lectura: la verificación antes de confirmar (CA-9), la confirmación (CA-10) y el
 * enlace usado si el servidor lo muestra (CA-11).
 */
export function IdentityReview({ title, description, student, period, ci, photoUrl, sentAt, children }: IdentityReviewProps) {
  return (
    <section aria-labelledby="registro-identidad-revision" className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 id="registro-identidad-revision" className="text-xl font-semibold text-foreground">
          {title}
        </h1>
        {description ? <p className="text-sm text-muted-foreground">{description}</p> : null}
      </div>

      <div className="flex gap-4 rounded-lg border border-border bg-subtle p-4">
        {photoUrl ? (
          <img src={photoUrl} alt="Su fotografía" className="h-32 w-[6.4rem] flex-none rounded-md object-cover" />
        ) : (
          <div className="flex h-32 w-[6.4rem] flex-none items-center justify-center rounded-md border border-border text-center text-xs text-muted-foreground">
            Foto registrada
          </div>
        )}
        <dl className="grid flex-1 grid-cols-[auto_1fr] content-start gap-x-3 gap-y-1 text-sm">
          <dt className="text-muted-foreground">Nombre</dt>
          <dd className="text-foreground">{student.nombre_completo}</dd>
          <dt className="text-muted-foreground">Código SIS</dt>
          <dd className="text-foreground">{student.cod_sis}</dd>
          {period ? (
            <>
              <dt className="text-muted-foreground">Período</dt>
              <dd className="text-foreground">{period}</dd>
            </>
          ) : null}
          <dt className="text-muted-foreground">CI</dt>
          <dd className="font-semibold text-foreground">{ci}</dd>
          {sentAt ? (
            <>
              <dt className="text-muted-foreground">Enviado</dt>
              <dd className="text-foreground">{sentAt}</dd>
            </>
          ) : null}
        </dl>
      </div>

      {children}
    </section>
  )
}
