import type { CreateExamFormData, SubjectCareerOption } from '../types/exams.types'
import { localToday, MAX_DURATION_MINUTES } from '../utils/examValidators'
import { DatePicker } from '@/components/common/DatePicker'
import { FormSelect, type FormSelectOption } from '@/components/common/FormSelect'
import { NumberInput } from '@/components/common/NumberInput'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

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
            <Label htmlFor="materia" className="text-foreground">Materia <span className="text-danger">*</span></Label>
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
            <Label htmlFor="nombre_examen" className="text-foreground">Nombre del examen <span className="text-danger">*</span></Label>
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

        {/*
          Se acomoda al ancho del formulario, no al de la pantalla (la columna de Resumen le quita espacio): una columna;
          desde 30rem, Fecha y Hora juntas con Duración debajo; desde 46rem, las tres en una fila. La hora toma el ancho
          que necesitan sus tres selects (auto), así «AM» nunca se corta.
        */}
        <div className="@container">
          <div className="grid items-start gap-3 @min-[30rem]:grid-cols-2 @min-[46rem]:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
            <div className="space-y-1">
              <Label htmlFor="fecha" className="text-foreground">Fecha <span className="text-danger">*</span></Label>
              <DatePicker id="fecha" lang="es-BO" min={localToday()} value={formData.fecha}
                placeholder="Seleccionar fecha" aria-invalid={Boolean(errors.fecha) || undefined}
                onChange={(fecha) => updateFormData({ fecha })} />
              {errors.fecha && <p className="text-xs font-medium text-danger">{errors.fecha}</p>}
            </div>
            <div className="space-y-1">
              <Label id="hora_inicio-label" htmlFor="hora_inicio" className="text-foreground">Hora de inicio <span className="text-danger">*</span></Label>
              <div role="group" aria-labelledby="hora_inicio-label" className="grid grid-cols-[1fr_1fr_1fr] gap-2">
                <FormSelect id="hora_inicio" listSize="compact" ariaLabel="Hora" placeholder="hh" options={HOUR_OPTIONS}
                  value={hasTime ? String(hour % 12 || 12) : undefined} invalid={Boolean(errors.hora_inicio)}
                  onValueChange={(value) => setTime(Number(value) % 12 + (period === 'PM' ? 12 : 0), minute)} />
                <FormSelect id="hora_inicio-minutos" listSize="compact" ariaLabel="Minutos" placeholder="mm" options={MINUTE_OPTIONS}
                  value={hasTime ? String(minute) : undefined} invalid={Boolean(errors.hora_inicio)}
                  onValueChange={(value) => setTime(hour, Number(value))} />
                <FormSelect id="hora_inicio-periodo" listSize="compact" ariaLabel="Período" placeholder="AM" options={PERIOD_OPTIONS}
                  value={hasTime ? period : undefined} invalid={Boolean(errors.hora_inicio)}
                  onValueChange={(value) => setTime(hour % 12 + (value === 'PM' ? 12 : 0), minute)} />
              </div>
              {errors.hora_inicio && <p className="text-xs font-medium text-danger">{errors.hora_inicio}</p>}
            </div>
            <div className="space-y-1">
              <Label htmlFor="duracion" className="text-foreground">Duración <span className="text-danger">*</span></Label>
              <NumberInput id="duracion" label="duración" suffix="min" min={1} max={MAX_DURATION_MINUTES}
                placeholder="90" value={formData.duracion || ''}
                onValueChange={(value) => updateFormData({ duracion: value === '' ? 0 : parseInt(value, 10) || 0 })}
                aria-invalid={Boolean(errors.duracion) || undefined} />
              {errors.duracion && <p className="text-xs font-medium text-danger">{errors.duracion}</p>}
            </div>
          </div>
        </div>

        <div className="space-y-1">
          <Label htmlFor="categoria" className="text-foreground">Categoría <span className="text-danger">*</span></Label>
          <FormSelect id="categoria" value={formData.categoria} placeholder="Seleccionar categoría"
              options={[
                { value: 'REGULAR', label: 'REGULAR' },
                { value: 'MESA', label: 'MESA' },
              ]}
              onValueChange={(value) => updateFormData({ categoria: value as CreateExamFormData['categoria'] })} />
        </div>
        <div className="space-y-1">
          <Label htmlFor="minutos_apertura" className="text-foreground">Apertura del control de ingreso</Label>
          <NumberInput id="minutos_apertura" label="minutos de apertura" suffix="min antes" min={0} max={120}
            value={formData.minutos_apertura === null ? '' : formData.minutos_apertura ?? 10}
            onValueChange={(value) => updateFormData({ minutos_apertura: value === '' ? null : Number(value) })}
            aria-invalid={Boolean(errors.minutos_apertura) || undefined} />
          {errors.minutos_apertura && <p className="text-xs font-medium text-danger">{errors.minutos_apertura}</p>}
        </div>
      </div>
    </section>
  )
}
