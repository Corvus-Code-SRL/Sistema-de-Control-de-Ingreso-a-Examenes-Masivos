import type { CreateExamFormData, SubjectCareerOption } from '../types/exams.types'
import { localToday, MAX_DURATION_MINUTES } from '../utils/examValidators'
import { DateInput } from '@/components/common/DateInput'
import { FormSelect, type FormSelectOption } from '@/components/common/FormSelect'
import { Input } from '@/components/ui/input'

interface Props {
  formData: CreateExamFormData
  subjects: SubjectCareerOption[]
  errors: Record<string, string>
  updateFormData: (fields: Partial<CreateExamFormData>) => void
}

const two = (value: number) => String(value).padStart(2, '0')
const HOUR_OPTIONS: FormSelectOption[] = Array.from({ length: 12 }, (_, index) => ({ value: String(index + 1), label: two(index + 1) }))
const MINUTE_OPTIONS: FormSelectOption[] = Array.from({ length: 60 }, (_, index) => ({ value: String(index), label: two(index) }))
const PERIOD_OPTIONS: FormSelectOption[] = [{ value: 'AM', label: 'AM' }, { value: 'PM', label: 'PM' }]

export function ExamForm({ formData, subjects, errors, updateFormData }: Props) {
  const [hour, minute] = (formData.hora_inicio || '08:00').split(':').map(Number)
  const period = hour < 12 ? 'AM' : 'PM'
  const hasTime = Boolean(formData.hora_inicio)

  const setTime = (nextHour: number, nextMinute: number) => {
    updateFormData({ hora_inicio: `${String(nextHour).padStart(2, '0')}:${String(nextMinute).padStart(2, '0')}` })
  }

  return (
    <section className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
      <div className="border-b border-border px-4 py-3">
        <h2 className="text-base font-semibold text-foreground">Datos generales</h2>
      </div>

      <div className="space-y-3 p-4">
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1">
            <label htmlFor="materia" className="block text-sm font-medium text-foreground">Materia <span className="text-danger">*</span></label>
            <FormSelect
              id="materia"
              value={formData.materia ? String(formData.materia.id_materia) : undefined}
              placeholder="Seleccionar materia..."
              invalid={Boolean(errors.materia)}
              options={subjects.filter((subject, index) =>
                subjects.findIndex((item) => item.id_materia === subject.id_materia) === index
              ).map((subject) => ({ value: String(subject.id_materia), label: subject.nombre }))}
              onValueChange={(value) => {
                const pair = subjects.find((subject) => String(subject.id_materia) === value)
                updateFormData({ materia: pair ? { id_carrera: pair.id_carrera, id_materia: pair.id_materia } : null })
              }}
            />
            {errors.materia && <p className="text-xs font-medium text-danger">{errors.materia}</p>}
          </div>
          <div className="space-y-1">
            <label htmlFor="nombre_examen" className="block text-sm font-medium text-foreground">Nombre del examen <span className="text-danger">*</span></label>
            <Input
              id="nombre_examen"
              type="text"
              placeholder="Ej. Primer Parcial"
              value={formData.nombre_examen}
              onChange={(event) => updateFormData({ nombre_examen: event.target.value })}
              aria-invalid={Boolean(errors.nombre_examen) || undefined}
            />
            {errors.nombre_examen && <p className="text-xs font-medium text-danger">{errors.nombre_examen}</p>}
          </div>
        </div>

        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          <div className="space-y-1">
            <label htmlFor="fecha" className="block text-sm font-medium text-foreground">Fecha <span className="text-danger">*</span></label>
            <DateInput id="fecha" lang="es-BO" min={localToday()} value={formData.fecha}
              placeholder="Seleccionar fecha" aria-invalid={Boolean(errors.fecha) || undefined}
              onChange={(event) => updateFormData({ fecha: event.target.value })} />
            {errors.fecha && <p className="text-xs font-medium text-danger">{errors.fecha}</p>}
          </div>
          <div className="space-y-1">
            <p id="hora_inicio-label" className="block text-sm font-medium text-foreground">Hora de inicio <span className="text-danger">*</span></p>
            <div role="group" aria-labelledby="hora_inicio-label" className="grid grid-cols-[1fr_1fr_1fr] gap-2">
              <FormSelect id="hora_inicio" ariaLabel="Hora" placeholder="hh" options={HOUR_OPTIONS}
                value={hasTime ? String(hour % 12 || 12) : undefined} invalid={Boolean(errors.hora_inicio)}
                onValueChange={(value) => setTime(Number(value) % 12 + (period === 'PM' ? 12 : 0), minute)} />
              <FormSelect id="hora_inicio-minutos" ariaLabel="Minutos" placeholder="mm" options={MINUTE_OPTIONS}
                value={hasTime ? String(minute) : undefined} invalid={Boolean(errors.hora_inicio)}
                onValueChange={(value) => setTime(hour, Number(value))} />
              <FormSelect id="hora_inicio-periodo" ariaLabel="Período" placeholder="AM" options={PERIOD_OPTIONS}
                value={hasTime ? period : undefined} invalid={Boolean(errors.hora_inicio)}
                onValueChange={(value) => setTime(hour % 12 + (value === 'PM' ? 12 : 0), minute)} />
            </div>
            {errors.hora_inicio && <p className="text-xs font-medium text-danger">{errors.hora_inicio}</p>}
          </div>
          <div className="space-y-1">
            <label htmlFor="duracion" className="block text-sm font-medium text-foreground">Duración <span className="text-danger">*</span></label>
            <div className="relative">
              <Input id="duracion" type="number" min={1} max={MAX_DURATION_MINUTES} step={1}
                placeholder="90" value={formData.duracion || ''}
                onChange={(event) => {
                  const value = event.target.value
                  updateFormData({ duracion: value === '' ? 0 : parseInt(value, 10) || 0 })
                }}
                aria-invalid={Boolean(errors.duracion) || undefined} className="pr-12" />
              <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted-foreground">min</span>
            </div>
            {errors.duracion && <p className="text-xs font-medium text-danger">{errors.duracion}</p>}
          </div>
        </div>

        <div className="space-y-1">
          <label htmlFor="categoria" className="block text-sm font-medium text-foreground">Categoría <span className="text-danger">*</span></label>
          <FormSelect id="categoria" value={formData.categoria} placeholder="Seleccionar categoría"
              options={[
                { value: 'REGULAR', label: 'REGULAR' },
                { value: 'MESA', label: 'MESA' },
              ]}
              onValueChange={(value) => updateFormData({ categoria: value as CreateExamFormData['categoria'] })} />
        </div>
        <div className="space-y-1">
          <label htmlFor="minutos_apertura" className="block text-sm font-medium text-foreground">Apertura del control de ingreso</label>
          <div className="relative">
              <Input id="minutos_apertura" type="number" min={0} max={120} step={1}
                value={formData.minutos_apertura === null ? '' : formData.minutos_apertura ?? 10}
                onChange={(event) => updateFormData({
                  minutos_apertura: event.target.value === '' ? null : Number(event.target.value),
                })}
                aria-invalid={Boolean(errors.minutos_apertura) || undefined} className="pr-24" />
              <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted-foreground">min antes</span>
          </div>
          {errors.minutos_apertura && <p className="text-xs font-medium text-danger">{errors.minutos_apertura}</p>}
        </div>
      </div>
    </section>
  )
}
