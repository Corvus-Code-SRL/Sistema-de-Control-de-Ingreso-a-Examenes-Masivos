import { useState, type FormEvent } from 'react'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { CI_COMPLEMENT_MAX_LENGTH, CI_MAX_LENGTH, formatExpiry, validateForm } from '../lib/identityValidation'
import type { IdentityFieldErrors, IdentityLinkStudent } from '../types/identityRegistration.types'
import { FacePhotoField } from './FacePhotoField'

export interface IdentityFormValues {
  ciNumero: string
  ciComplemento: string
  foto: File
}

interface IdentityRegistrationFormProps {
  student: IdentityLinkStudent
  period: string | null
  expiresAt: string
  /** Lo que ya había escrito, al volver de la verificación para editar. */
  initial: IdentityFormValues | null
  /** Errores que devolvió el servidor al confirmar; se muestran junto a cada campo. */
  serverErrors: IdentityFieldErrors
  onContinue: (values: IdentityFormValues) => void
}

const IDS = {
  confirm: 'registro-identidad-confirmacion',
  number: 'registro-identidad-ci-numero',
  complement: 'registro-identidad-ci-complemento',
}

/**
 * Paso 1 de HU-069 (CA-1, CA-4 a CA-8): captura. Los datos del estudiante son de solo lectura; el estudiante
 * y el período los decide el servidor a partir del token. «Continuar» valida y lleva a la verificación; no
 * guarda nada.
 */
export function IdentityRegistrationForm({
  student,
  period,
  expiresAt,
  initial,
  serverErrors,
  onContinue,
}: IdentityRegistrationFormProps) {
  const [confirmed, setConfirmed] = useState(initial !== null)
  const [ciNumero, setCiNumero] = useState(initial?.ciNumero ?? '')
  const [ciComplemento, setCiComplemento] = useState(initial?.ciComplemento ?? '')
  const [foto, setFoto] = useState<File | null>(initial?.foto ?? null)
  const [clientErrors, setClientErrors] = useState<IdentityFieldErrors>({})

  const errors: IdentityFieldErrors = { ...serverErrors, ...clientErrors }

  function clearError(field: keyof IdentityFieldErrors) {
    setClientErrors((current) => {
      const next = { ...current }
      delete next[field]

      return next
    })
  }

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const found = validateForm({ confirmed, ciNumero, ciComplemento, foto })
    setClientErrors(found)

    if (Object.keys(found).length > 0 || !foto) return

    onContinue({ ciNumero, ciComplemento, foto })
  }

  return (
    <form onSubmit={handleSubmit} noValidate className="flex flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold text-foreground">Registro de identidad</h1>
        <p className="text-sm text-muted-foreground">
          Confirme sus datos y registre su CI y una foto de su rostro para el control de ingreso de sus exámenes.
        </p>
      </div>

      <section aria-labelledby="registro-identidad-datos" className="flex flex-col gap-3 rounded-lg border border-border bg-sunken p-4">
        <h2 id="registro-identidad-datos" className="text-sm font-semibold text-foreground">
          Sus datos
        </h2>
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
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
        </dl>
        <div className="flex items-start gap-2">
          <Checkbox
            id={IDS.confirm}
            checked={confirmed}
            aria-invalid={errors.confirmacion ? true : undefined}
            aria-describedby={errors.confirmacion ? `${IDS.confirm}-error` : undefined}
            onCheckedChange={(value) => {
              setConfirmed(value === true)
              clearError('confirmacion')
            }}
          />
          <Label htmlFor={IDS.confirm} className="text-sm font-normal">
            Confirmo que estos datos son míos.
          </Label>
        </div>
        {errors.confirmacion ? (
          <p id={`${IDS.confirm}-error`} className="text-xs text-danger-fg">
            {errors.confirmacion}
          </p>
        ) : null}
      </section>

      <div className="flex flex-col gap-2">
        <div className="grid grid-cols-[1fr_7rem] items-end gap-3">
          <div className="flex flex-col gap-1.5">
            <Label htmlFor={IDS.number}>
              Número de CI <span aria-hidden="true">*</span>
            </Label>
            <Input
              id={IDS.number}
              inputMode="numeric"
              autoComplete="off"
              placeholder="Ej.: 7894561"
              maxLength={CI_MAX_LENGTH + 4}
              value={ciNumero}
                aria-invalid={errors.ci_numero ? true : undefined}
              aria-describedby={`${IDS.number}-ayuda${errors.ci_numero ? ` ${IDS.number}-error` : ''}`}
              onChange={(event) => {
                setCiNumero(event.target.value)
                clearError('ci_numero')
              }}
            />
          </div>
          <div className="flex flex-col gap-1.5">
            {/* «(opcional)» solo para lectores de pantalla: a la vista ya lo dice la ayuda de abajo y así la etiqueta
                cabe en una línea, alineada con «Número de CI». */}
            <Label htmlFor={IDS.complement}>
              Compl.<span className="sr-only"> (opcional)</span>
            </Label>
            <Input
              id={IDS.complement}
              autoComplete="off"
              autoCapitalize="characters"
              placeholder="Ej.: 1B"
              maxLength={CI_COMPLEMENT_MAX_LENGTH + 2}
              value={ciComplemento}
                aria-invalid={errors.ci_complemento ? true : undefined}
              aria-describedby={errors.ci_complemento ? `${IDS.complement}-error` : undefined}
              onChange={(event) => {
                setCiComplemento(event.target.value.toUpperCase())
                clearError('ci_complemento')
              }}
            />
          </div>
        </div>
        {errors.ci_numero ? (
          <p id={`${IDS.number}-error`} className="text-xs text-danger-fg">
            {errors.ci_numero}
          </p>
        ) : null}
        {errors.ci_complemento ? (
          <p id={`${IDS.complement}-error`} className="text-xs text-danger-fg">
            {errors.ci_complemento}
          </p>
        ) : null}
        <p id={`${IDS.number}-ayuda`} className="text-xs text-muted-foreground">
          El complemento es opcional. Máximo {CI_MAX_LENGTH} caracteres en total.
        </p>
      </div>

      <FacePhotoField
        file={foto}
        error={errors.foto}
        onChange={(file, problem) => {
          setFoto(file)
          setClientErrors((current) => {
            const next = { ...current }
            delete next.foto
            if (problem) next.foto = problem

            return next
          })
        }}
      />

      <p className="text-xs text-muted-foreground">Enlace personal de un solo uso. Vence el {formatExpiry(expiresAt)}.</p>

      <Button type="submit" size="lg">
        Continuar
      </Button>
    </form>
  )
}
