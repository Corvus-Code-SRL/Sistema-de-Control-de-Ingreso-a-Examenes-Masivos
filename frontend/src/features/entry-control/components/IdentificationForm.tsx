import type { FormEvent } from 'react'
import { ArrowRight } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { StudentSearch } from './StudentSearch'
import { IdentifierSuggestions } from './IdentifierSuggestions'
import type { StudentMatch, StudentSearchSource } from '../types/entry-control.types'
import { CI_INPUT_MAX_LENGTH } from '@/lib/ci'
import { isValidCi, isValidSis, SIS_LENGTH } from '../utils/identificationValidation'
import { Spinner } from '@/components/ui/spinner'

interface Props {
  examId: number
  sis: string
  ci: string
  /** Texto de la búsqueda por nombre; se conserva hasta verificar. */
  name: string
  disabled: boolean
  busy: boolean
  onSisChange: (value: string) => void
  onCiChange: (value: string) => void
  onNameChange: (value: string) => void
  onSelect: (student: StudentMatch) => void
  onVerify: () => void
  /** Sugerencias y búsqueda por nombre; dependen del control abierto, así que el ingreso con retraso las apaga. */
  suggestions?: boolean
  /** Fuente de las sugerencias; por defecto, la del control de ingreso (HU-032). */
  searchSource?: StudentSearchSource
}

export function IdentificationForm(props: Props) {
  const suggestions = props.suggestions ?? true
  function submit(event: FormEvent) { event.preventDefault(); props.onVerify() }
  const sisField = <Input id="entry-sis" inputMode="numeric" autoComplete="off" value={props.sis} onChange={(event) => props.onSisChange(event.target.value)} placeholder="Ej: 202301903" className="sciem-tnum" maxLength={SIS_LENGTH} disabled={props.disabled} />

  return (
    <section className="rounded-xl border bg-card p-4 shadow-sm sm:p-6" aria-labelledby="verify-heading">
      <div className="mb-5">
        <h2 id="verify-heading" className="sciem-h2">Verificar información de estudiante</h2>
        <p className="mt-1 text-sm text-muted-foreground">Ingrese el código SIS o el CI para verificar al estudiante.</p>
      </div>
      <form onSubmit={submit} className="space-y-4">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
          <div className="self-start space-y-1.5">
            <Label htmlFor="entry-sis">Código SIS</Label>
            {suggestions
              ? <IdentifierSuggestions examId={props.examId} query={props.sis} disabled={props.disabled} onSelect={props.onSelect} searchSource={props.searchSource}>{sisField}</IdentifierSuggestions>
              : sisField}
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="entry-ci">Carnet de identidad (CI)</Label>
            <Input id="entry-ci" autoComplete="off" autoCapitalize="characters" value={props.ci} onChange={(event) => props.onCiChange(event.target.value)} placeholder="Ej: 9342145 o 9342145-1B" className="sciem-tnum" maxLength={CI_INPUT_MAX_LENGTH} disabled={props.disabled} />
            <p className="text-xs text-muted-foreground">El CI no se muestra ni se guarda: el sistema solo lo compara.</p>
          </div>
        </div>
        {suggestions && <StudentSearch examId={props.examId} value={props.name} onValueChange={props.onNameChange} onSelect={props.onSelect} disabled={props.disabled} searchSource={props.searchSource} />}
        <Button type="submit" size="lg" className="w-full" disabled={props.disabled || props.busy || (props.sis === '' && props.ci === '') || (props.sis !== '' && !isValidSis(props.sis)) || !isValidCi(props.ci)}>
          {props.busy ? <Spinner aria-hidden="true" /> : <ArrowRight className="size-4" aria-hidden="true" />}
          {props.busy ? 'Verificando…' : 'Verificar estudiante'}
        </Button>
      </form>
    </section>
  )
}
