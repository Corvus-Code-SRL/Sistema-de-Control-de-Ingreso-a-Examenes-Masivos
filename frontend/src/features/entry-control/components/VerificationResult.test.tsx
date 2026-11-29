import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { VerificationResult } from './VerificationResult'
import type { Verification } from '../types/entry-control.types'

const result: Verification = {
  veredicto: 'AUTORIZADO', motivo: 'Estudiante inscrito.', autorizado: true,
  estudiante: {
    id_estudiante: 9501, cod_sis: '202150001', nombre_completo: 'Adriana Arnez Céspedes',
    ci_pendiente: false, carrera: 'Ingeniería de Sistemas', foto_url: null,
  },
  grupo: { id_grupo: 1, num_grupo: '1' }, ambiente_asignado: { id_ambiente: 5, nro_aula: '691A' },
  antecedentes: { total: 0, latest: null }, ingreso_previo: null,
}

function renderResult(photoUrl: string | null) {
  render(<VerificationResult
    result={{ ...result, estudiante: { ...result.estudiante!, foto_url: photoUrl } }}
    busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
  />)
}

function mockImage(naturalWidth: number) {
  class TestImage extends EventTarget {
    complete = true
    naturalWidth = naturalWidth
    crossOrigin: string | null = null
    referrerPolicy = ''
    src = ''
  }
  vi.stubGlobal('Image', TestImage)
}

afterEach(() => vi.unstubAllGlobals())

describe('VerificationResult fotografía', () => {
  it('muestra las iniciales cuando el estudiante no tiene foto', () => {
    renderResult(null)
    expect(screen.getByText('AA')).toBeInTheDocument()
    expect(screen.getByText('Sin fotografía')).toBeInTheDocument()
    expect(screen.getByText('No ingresado')).toBeInTheDocument()
    expect(screen.getByText('Aula 691A')).toBeInTheDocument()
    expect(screen.queryByRole('img', { name: /Fotografía de/ })).not.toBeInTheDocument()
  })

  it('muestra una URL de foto independiente del proveedor', async () => {
    mockImage(320)
    const url = 'https://res.cloudinary.com/sciem/image/upload/estudiantes/9501.webp'
    renderResult(url)
    expect(await screen.findByRole('img', { name: 'Fotografía de Adriana Arnez Céspedes' }))
      .toHaveAttribute('src', url)
    expect(screen.queryByText('Sin fotografía')).not.toBeInTheDocument()
  })

  it('regresa a las iniciales si la imagen no carga', async () => {
    mockImage(0)
    renderResult('https://minio.example.invalid/estudiantes/9501.webp')
    expect(await screen.findByText('AA')).toBeInTheDocument()
    expect(await screen.findByText('Sin fotografía')).toBeInTheDocument()
  })
})

describe('VerificationResult estudiante excepcional (HU-023)', () => {
  it('muestra la marca y el motivo solo cuando el estudiante es excepcional', () => {
    const { rerender } = render(<VerificationResult
      result={{ ...result, es_excepcional: true, motivo_excepcional: 'Convalidación aprobada' }}
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)
    expect(screen.getByText('Excepcional')).toBeInTheDocument()
    expect(screen.getByText('Motivo: Convalidación aprobada')).toBeInTheDocument()

    rerender(<VerificationResult
      result={result} busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)
    expect(screen.queryByText('Excepcional')).not.toBeInTheDocument()
  })
})

describe('VerificationResult CI', () => {
  it('muestra el CI coincidente, el grupo y el aula como en la ficha', () => {
    render(<VerificationResult
      result={{ ...result, estudiante: { ...result.estudiante!, ci_estado: 'COINCIDE' } }}
      presentedCi="7100001" subjectName="Cálculo I"
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)

    expect(screen.getByText('CI').nextElementSibling).toHaveTextContent('7100001 · coincide')
    expect(screen.getByText('Carrera').nextElementSibling).toHaveTextContent('Ingeniería de Sistemas')
    expect(screen.getByText('Grupo 1 · Cálculo I')).toBeInTheDocument()
    expect(screen.getByText('Aula 691A')).toBeInTheDocument()
  })

  it('con la lista separada por grupo muestra también el docente del grupo (HU-027)', () => {
    render(<VerificationResult
      result={{ ...result, grupo: { id_grupo: 3, num_grupo: '3', docente: 'Luis Vargas' } }}
      presentedCi="7100001" subjectName="Cálculo I"
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)

    expect(screen.getByText('Grupo 3 · Cálculo I · Luis Vargas')).toBeInTheDocument()
  })

  it('muestra CI no coincide y no ofrece aceptar el ingreso', () => {
    render(<VerificationResult
      result={{
        ...result, veredicto: 'CI_NO_COINCIDE', motivo: 'El CI no coincide con el registrado', autorizado: false,
        estudiante: { ...result.estudiante!, ci_estado: 'NO_COINCIDE' },
      }}
      presentedCi="1234567" busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)

    expect(screen.getByRole('heading', { name: 'CI NO COINCIDE' })).toBeInTheDocument()
    expect(screen.getByText('El CI no coincide con el registrado')).toBeInTheDocument()
    expect(screen.getByText('CI').nextElementSibling).toHaveTextContent('1234567 · No coincide')
    expect(screen.queryByRole('button', { name: 'Aceptar ingreso' })).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Siguiente estudiante' })).toBeInTheDocument()
  })
})

describe('VerificationResult reporte de incidencia', () => {
  it('ofrece reportar un ingreso duplicado y conserva siguiente estudiante', () => {
    const onReport = vi.fn()
    render(<VerificationResult
      result={{ ...result, veredicto: 'DUPLICADO', autorizado: false }}
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}} onReport={onReport}
    />)

    fireEvent.click(screen.getByRole('button', { name: 'Reportar incidencia' }))
    expect(onReport).toHaveBeenCalledOnce()
    expect(screen.getByRole('button', { name: 'Siguiente estudiante' })).toBeInTheDocument()
  })

  it('no ofrece reportar cuando no se identificó a un estudiante', () => {
    render(<VerificationResult
      result={{ ...result, veredicto: 'NO_ENCONTRADO', autorizado: false, estudiante: null }}
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}} onReport={() => {}}
    />)
    expect(screen.queryByRole('button', { name: 'Reportar incidencia' })).not.toBeInTheDocument()
  })
})

describe('VerificationResult inscripción y riesgo', () => {
  it('muestra la ficha y la alerta de un alumno ajeno sin permitir confirmar', () => {
    render(<VerificationResult
      result={{
        ...result,
        veredicto: 'NO_PERTENECE',
        autorizado: false,
        estudiante: { ...result.estudiante!, carrera: null },
        grupo: null,
        motivo: 'No pertenece a los grupos de este examen',
        antecedentes: {
          total: 1,
          latest: { tipo_falta: 'Suplantación', fecha_registro: '2026-10-13' },
        },
      }}
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)

    expect(screen.getByText('Adriana Arnez Céspedes')).toBeInTheDocument()
    expect(screen.getByText('No inscrito en este examen')).toBeInTheDocument()
    expect(screen.getByText('Carrera').nextElementSibling).toHaveTextContent('No disponible')
    expect(screen.getByText('Este estudiante tiene un registro en la Central de Riesgo')).toBeInTheDocument()
    expect(screen.getByText('Suplantación · 2026-10-13')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Aceptar ingreso' })).not.toBeInTheDocument()
  })

  it('muestra el total plural y el último registro sin impedir confirmar', () => {
    render(<VerificationResult
      result={{ ...result, antecedentes: {
        total: 3, latest: { tipo_falta: 'Suplantación', fecha_registro: '2026-10-14' },
      } }}
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)

    expect(screen.getByText('Este estudiante tiene 3 registros en la Central de Riesgo')).toBeInTheDocument()
    expect(screen.getByText('Suplantación · 2026-10-14')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Aceptar ingreso' })).toBeInTheDocument()
  })

  it('identifica al inscrito no habilitado sin perder su ficha', () => {
    render(<VerificationResult
      result={{ ...result, veredicto: 'NO_HABILITADO', autorizado: false }}
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)

    expect(screen.getByText('No habilitado para este examen')).toBeInTheDocument()
    expect(screen.getByText('Adriana Arnez Céspedes')).toBeInTheDocument()
  })
})

describe('VerificationResult acciones configurables', () => {
  const lateActions = {
    confirmLabel: 'Enviar solicitud', busyLabel: 'Enviando…', rejectLabel: 'Cancelar', recordsAttempt: false,
  }

  it('por omisión conserva las acciones del control de ingreso', () => {
    const denied = { ...result, veredicto: 'CI_NO_COINCIDE', autorizado: false }
    const { rerender } = render(<VerificationResult
      result={result} busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)

    expect(screen.getByRole('button', { name: 'Rechazar' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Aceptar ingreso' })).toBeInTheDocument()

    rerender(<VerificationResult
      result={denied} busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)
    expect(screen.getByText('Intento registrado con hora, ambiente y controlador.')).toBeInTheDocument()
  })

  it('usa los textos del flujo y llama a sus acciones', () => {
    const onConfirm = vi.fn()
    const onReject = vi.fn()
    render(<VerificationResult
      result={result} busy={false} onConfirm={onConfirm} onReject={onReject} onNext={() => {}}
      actions={lateActions}
    />)

    fireEvent.click(screen.getByRole('button', { name: 'Enviar solicitud' }))
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))

    expect(onConfirm).toHaveBeenCalledTimes(1)
    expect(onReject).toHaveBeenCalledTimes(1)
    expect(screen.queryByRole('button', { name: 'Aceptar ingreso' })).not.toBeInTheDocument()
  })

  it('muestra el texto de espera del flujo mientras está ocupado', () => {
    render(<VerificationResult
      result={result} busy onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
      actions={lateActions}
    />)

    expect(screen.getByRole('button', { name: 'Enviando…' })).toBeDisabled()
  })

  it('sin intento registrado omite la nota del rechazo', () => {
    render(<VerificationResult
      result={{ ...result, veredicto: 'CI_NO_COINCIDE', autorizado: false }}
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
      actions={lateActions}
    />)

    expect(screen.queryByText('Intento registrado con hora, ambiente y controlador.')).not.toBeInTheDocument()
  })

  it('agrega contenido propio antes de los botones', () => {
    render(<VerificationResult
      result={result} busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
      extra={<p>Selector de ambiente</p>}
    />)

    expect(screen.getByText('Selector de ambiente')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Aceptar ingreso' })).toBeInTheDocument()
  })

  it('el pie propio reemplaza los botones', () => {
    render(<VerificationResult
      result={result} busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
      footer={<button type="button">Autorizar</button>}
    />)

    expect(screen.getByRole('button', { name: 'Autorizar' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Aceptar ingreso' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Rechazar' })).not.toBeInTheDocument()
  })
})

describe('VerificationResult reporte pendiente', () => {
  it('muestra el aviso sin bloquear la decisión de ingreso', () => {
    const onConfirm = vi.fn()
    render(<VerificationResult
      result={{ ...result, reporte_pendiente: true }}
      busy={false} onConfirm={onConfirm} onReject={() => {}} onNext={() => {}}
    />)

    expect(screen.getByText('Este estudiante tiene un reporte pendiente en este examen.')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Aceptar ingreso' }))
    expect(onConfirm).toHaveBeenCalledOnce()
  })
})

describe('VerificationResult comparación del CI en el servidor', () => {
  function renderWithCi(ciEstado: 'COINCIDE' | 'NO_COINCIDE' | 'NO_REGISTRADO' | 'NO_PRESENTADO', presentedCi?: string) {
    render(<VerificationResult
      result={{ ...result, estudiante: { ...result.estudiante!, ci_estado: ciEstado } }}
      presentedCi={presentedCi}
      busy={false} onConfirm={() => {}} onReject={() => {}} onNext={() => {}}
    />)
  }

  it('muestra lo que se escribió y que coincide, según el servidor', () => {
    renderWithCi('COINCIDE', '7100001')

    expect(screen.getByText('7100001')).toBeInTheDocument()
    expect(screen.getByText(/coincide/)).toBeInTheDocument()
  })

  it('con otro CI muestra No coincide y nunca el CI registrado', () => {
    renderWithCi('NO_COINCIDE', '7100002')

    expect(screen.getByText(/No coincide/)).toBeInTheDocument()
    expect(screen.queryByText(/registrado:/)).not.toBeInTheDocument()
  })

  it('avisa si el estudiante todavía no tiene CI registrado', () => {
    renderWithCi('NO_REGISTRADO', '7100001')

    expect(screen.getByText(/sin CI registrado/)).toBeInTheDocument()
  })

  it('sin CI escrito dice que no se ingresó', () => {
    renderWithCi('NO_PRESENTADO')

    expect(screen.getByText('No ingresado')).toBeInTheDocument()
  })
})
