import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { describe, expect, it, vi } from 'vitest'
import type { StudentMatch, StudentSearchSource } from '../types/entry-control.types'
import { IdentificationForm } from './IdentificationForm'

const lucia: StudentMatch = { id_estudiante: 501, cod_sis: '202301903', nombre_completo: 'Lucía Fernández Rojas' }

function searchSource(): StudentSearchSource {
  return { byName: vi.fn().mockResolvedValue([lucia]), bySis: vi.fn().mockResolvedValue([]) }
}

/** Como las páginas: el nombre, el SIS y el CI viven fuera del formulario. */
function Harness({ source, onVerify = vi.fn() }: { source: StudentSearchSource; onVerify?: () => void }) {
  const [sis, setSis] = useState('')
  const [ci, setCi] = useState('')
  const [name, setName] = useState('')

  return (
    <>
      <IdentificationForm
        examId={7}
        sis={sis}
        ci={ci}
        name={name}
        disabled={false}
        busy={false}
        onSisChange={setSis}
        onCiChange={setCi}
        onNameChange={setName}
        onSelect={(student) => setSis(student.cod_sis)}
        onVerify={onVerify}
        searchSource={source}
      />
      <button type="button" onClick={() => { setSis(''); setCi(''); setName('') }}>Limpiar</button>
    </>
  )
}

const nameField = () => screen.getByLabelText('Buscar estudiante por nombre')

describe('IdentificationForm: el valor elegido se queda en el campo', () => {
  it('el nombre elegido permanece y completa el código SIS, sin volver a buscar', async () => {
    const source = searchSource()
    render(<Harness source={source} />)

    await userEvent.type(nameField(), 'lucia')
    await userEvent.click(await screen.findByRole('button', { name: /Lucía Fernández Rojas/ }))

    expect(nameField()).toHaveValue('Lucía Fernández Rojas')
    expect(screen.getByLabelText('Código SIS')).toHaveValue('202301903')
    // El panel no se reabre con el nombre completo y no hay una segunda consulta.
    await new Promise((resolve) => setTimeout(resolve, 450))
    expect(screen.queryByRole('group', { name: 'Resultados por nombre' })).not.toBeInTheDocument()
    expect(source.byName).toHaveBeenCalledTimes(1)
  })

  it('editar el nombre elegido vuelve a buscar', async () => {
    const source = searchSource()
    render(<Harness source={source} />)

    await userEvent.type(nameField(), 'lucia')
    await userEvent.click(await screen.findByRole('button', { name: /Lucía Fernández Rojas/ }))
    await userEvent.type(nameField(), 'x')

    await screen.findByRole('group', { name: 'Resultados por nombre' })
    expect(source.byName).toHaveBeenCalledTimes(2)
  })

  it('el CI se conserva hasta que se limpian los tres campos', async () => {
    render(<Harness source={searchSource()} />)

    await userEvent.type(screen.getByLabelText('Carnet de identidad (CI)'), '9342145')
    await userEvent.type(nameField(), 'lucia')
    await userEvent.click(await screen.findByRole('button', { name: /Lucía Fernández Rojas/ }))

    expect(screen.getByLabelText('Carnet de identidad (CI)')).toHaveValue('9342145')

    await userEvent.click(screen.getByRole('button', { name: 'Limpiar' }))

    expect(nameField()).toHaveValue('')
    expect(screen.getByLabelText('Código SIS')).toHaveValue('')
    expect(screen.getByLabelText('Carnet de identidad (CI)')).toHaveValue('')
  })
})
