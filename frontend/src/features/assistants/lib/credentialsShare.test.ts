import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  buildShareMessage,
  canNativeShare,
  loginUrl,
  shareFileName,
  telegramShareUrl,
  whatsappShareUrl,
  type ShareableCredentials,
} from './credentialsShare'

const credentials: ShareableCredentials = {
  assistantName: 'Rosa María Aguilar Peña',
  examName: 'Parcial de Cálculo I',
  classroomName: '691A',
  code: 'TMP4999',
  password: 'Xk3pQ7mNd2',
}

afterEach(() => {
  vi.unstubAllEnvs()
  vi.unstubAllGlobals()
})

describe('buildShareMessage', () => {
  it('lleva auxiliar, examen, ambiente, código, contraseña, enlace y vigencia', () => {
    const message = buildShareMessage(credentials, 'https://sciem.umss.edu/login')

    expect(message).toBe(
      [
        'SCIEM — Acceso de auxiliar temporal',
        'Auxiliar: Rosa María Aguilar Peña',
        'Examen: Parcial de Cálculo I',
        'Ambiente: 691A',
        'Código: TMP4999',
        'Contraseña: Xk3pQ7mNd2',
        'Ingreso: https://sciem.umss.edu/login',
        'Válida hasta las 23:59 del día del examen.',
      ].join('\n')
    )
  })

  it('omite el examen y el ambiente cuando no se conocen', () => {
    const message = buildShareMessage({ ...credentials, examName: null, classroomName: null }, 'https://x/login')

    expect(message).not.toContain('Examen:')
    expect(message).not.toContain('Ambiente:')
  })
})

describe('loginUrl', () => {
  it('usa VITE_PUBLIC_APP_URL sin la barra final', () => {
    vi.stubEnv('VITE_PUBLIC_APP_URL', 'https://sciem.umss.edu/')

    expect(loginUrl()).toBe('https://sciem.umss.edu/login')
  })

  it('sin configuración usa el origen de la página', () => {
    vi.stubEnv('VITE_PUBLIC_APP_URL', '')

    expect(loginUrl()).toBe(`${window.location.origin}/login`)
  })
})

describe('enlaces de compartir', () => {
  it('codifican el mensaje para WhatsApp y Telegram', () => {
    const message = 'Código: TMP1 & clave'

    expect(whatsappShareUrl(message)).toBe(`https://wa.me/?text=${encodeURIComponent(message)}`)
    expect(telegramShareUrl(message, 'https://x/login')).toBe(
      `https://t.me/share/url?url=${encodeURIComponent('https://x/login')}&text=${encodeURIComponent(message)}`
    )
  })

  it('el nombre del archivo lleva el código y nunca la contraseña', () => {
    expect(shareFileName('TMP4999')).toBe('credenciales-tmp4999.txt')
  })
})

describe('canNativeShare', () => {
  it('es verdadero solo si el navegador ofrece navigator.share', () => {
    vi.stubGlobal('navigator', { ...navigator })
    expect(canNativeShare('texto')).toBe(false)

    vi.stubGlobal('navigator', { share: vi.fn() })
    expect(canNativeShare('texto')).toBe(true)

    vi.stubGlobal('navigator', { share: vi.fn(), canShare: () => false })
    expect(canNativeShare('texto')).toBe(false)
  })
})
