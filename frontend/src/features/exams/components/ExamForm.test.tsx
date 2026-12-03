
import { useState } from 'react'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'

import { ExamForm } from './ExamForm'
import { ExamAmbientesForm } from './ExamAmbientesForm'
import type {
  Classroom,
  CreateExamFormData,
  SubjectCareerOption,
} from '../types/exams.types'

const classrooms: Classroom[] = [
  { id_ambiente: 1, nro_aula: '691A', capacidad: 40 },
  { id_ambiente: 2, nro_aula: '691B', capacidad: 35 },
  { id_ambiente: 3, nro_aula: '691C', capacidad: 50 },
]

const initialForm: CreateExamFormData = {
  nombre_examen: '',
  materia: null,
  categoria: 'REGULAR',
  fecha: '',
  hora_inicio: '',
  duracion: 90,
  ambientes: [],
  grupos: [],
  normas: '',
}

function ExamFormHarness({
  initialAmbientes = [],
  subjects = [],
  onUpdate,
}: {
  initialAmbientes?: number[]
  subjects?: SubjectCareerOption[]
  /** Espía de lo que `ExamForm` entrega al formulario, que es lo que luego se envía. */
  onUpdate?: (fields: Partial<CreateExamFormData>) => void
}) {
  const [formData, setFormData] = useState<CreateExamFormData>({
    ...initialForm,
    ambientes: initialAmbientes,
  })

  return (
    <>
      <ExamForm
        formData={formData}
        subjects={subjects}
        errors={{}}
        updateFormData={(fields) => {
          onUpdate?.(fields)
          setFormData((previous) => ({ ...previous, ...fields }))
        }}
      />
      <ExamAmbientesForm
        classrooms={classrooms}
        selectedRoomIds={formData.ambientes}
        updateFormData={(fields) => setFormData((previous) => ({ ...previous, ...fields }))}
      />
    </>
  )
}

describe('ExamForm - materias', () => {
  it('muestra una opción por materia aunque esté en varias carreras', async () => {
    render(<ExamFormHarness subjects={[
      { id_carrera: 1, id_materia: 10, nombre: 'Bases de Datos I', codigo: 'BD', carrera: 'Sistemas', es_mia: true },
      { id_carrera: 2, id_materia: 10, nombre: 'Bases de Datos I', codigo: 'BD', carrera: 'Informática', es_mia: true },
    ]} />)

    await userEvent.click(screen.getByRole('combobox', { name: 'Materia *' }))
    expect(screen.getAllByRole('option', { name: 'Bases de Datos I' })).toHaveLength(1)
    await userEvent.click(screen.getByRole('option', { name: 'Bases de Datos I' }))
    expect(screen.getByRole('combobox', { name: 'Materia *' })).toHaveTextContent('Bases de Datos I')
  })
})

describe('ExamForm - hora', () => {
  it('permite elegir hora y minutos en formato AM/PM', async () => {
    const user = userEvent.setup()
    const onUpdate = vi.fn()
    render(<ExamFormHarness onUpdate={onUpdate} />)

    const time = screen.getByRole('group', { name: /Hora de inicio/ })
    const pick = async (field: string, option: string) => {
      await user.click(within(time).getByRole('combobox', { name: field }))
      await user.click(screen.getByRole('option', { name: option }))
    }

    await pick('Hora', '09')
    await pick('Minutos', '30')
    await pick('Período', 'PM')

    expect(within(time).getByRole('combobox', { name: 'Hora' })).toHaveTextContent('09')
    expect(within(time).getByRole('combobox', { name: 'Minutos' })).toHaveTextContent('30')
    expect(within(time).getByRole('combobox', { name: 'Período' })).toHaveTextContent('PM')
    // 9:30 PM viaja en formato de 24 horas.
    expect(onUpdate).toHaveBeenLastCalledWith({ hora_inicio: '21:30' })
  })
})

describe('ExamForm - apertura', () => {
  it('permite configurar los minutos antes del examen', async () => {
    render(<ExamFormHarness />)
    const opening = screen.getByRole('spinbutton', { name: 'Apertura del control de ingreso' })
    expect(opening).toHaveValue(10)
    await userEvent.clear(opening)
    await userEvent.type(opening, '25')
    expect(opening).toHaveValue(25)
  })
})

describe('ExamForm - ambientes (HU-024, CA-3)', () => {
  it('permite seleccionar dos ambientes sin reemplazar el primero', async () => {
    const user = userEvent.setup()

    render(<ExamFormHarness />)

    const aulaA = screen.getByRole('checkbox', {
      name: /aula 691a/i,
    })

    const aulaB = screen.getByRole('checkbox', {
      name: /aula 691b/i,
    })

    await user.click(aulaA)
    await user.click(aulaB)

    expect(aulaA).toBeChecked()
    expect(aulaB).toBeChecked()
  })

  it('permite deseleccionar un ambiente', async () => {
    const user = userEvent.setup()

    render(<ExamFormHarness initialAmbientes={[1, 2]} />)

    const aulaA = screen.getByRole('checkbox', {
      name: /aula 691a/i,
    })

    const aulaB = screen.getByRole('checkbox', {
      name: /aula 691b/i,
    })

    await user.click(aulaB)

    expect(aulaA).toBeChecked()
    expect(aulaB).not.toBeChecked()
  })

  it('conserva los ambientes previamente seleccionados al abrir el formulario', () => {
    render(<ExamFormHarness initialAmbientes={[2, 3]} />)

    expect(
      screen.getByRole('checkbox', { name: /aula 691a/i })
    ).not.toBeChecked()

    expect(
      screen.getByRole('checkbox', { name: /aula 691b/i })
    ).toBeChecked()

    expect(
      screen.getByRole('checkbox', { name: /aula 691c/i })
    ).toBeChecked()
  })
})
