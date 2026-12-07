import { afterEach, describe, expect, it, vi } from 'vitest'

async function loadEnv() {
  vi.resetModules()
  return (await import('./env')).env
}

afterEach(() => {
  vi.unstubAllEnvs()
})

describe('env · intervalos de sondeo del horario oficial (HU-047)', () => {
  it('usa 3000 ms con un examen en curso y 15000 ms sin él cuando no se configuran', async () => {
    vi.stubEnv('VITE_EXAM_SCHEDULE_POLL_ACTIVE_MS', '')
    vi.stubEnv('VITE_EXAM_SCHEDULE_POLL_INACTIVE_MS', '')
    const env = await loadEnv()

    expect(env.examSchedulePollActiveMs).toBe(3_000)
    expect(env.examSchedulePollInactiveMs).toBe(15_000)
  })

  it('lee los valores configurados', async () => {
    vi.stubEnv('VITE_EXAM_SCHEDULE_POLL_ACTIVE_MS', '5000')
    vi.stubEnv('VITE_EXAM_SCHEDULE_POLL_INACTIVE_MS', '30000')
    const env = await loadEnv()

    expect(env.examSchedulePollActiveMs).toBe(5_000)
    expect(env.examSchedulePollInactiveMs).toBe(30_000)
  })

  it.each(['abc', '0', '-100', 'NaN', 'Infinity'])('un valor inválido (%s) vuelve al predeterminado', async (value) => {
    vi.stubEnv('VITE_EXAM_SCHEDULE_POLL_ACTIVE_MS', value)
    vi.stubEnv('VITE_EXAM_SCHEDULE_POLL_INACTIVE_MS', value)
    const env = await loadEnv()

    expect(env.examSchedulePollActiveMs).toBe(3_000)
    expect(env.examSchedulePollInactiveMs).toBe(15_000)
  })
})

describe('env · dirección pública de la aplicación', () => {
  it('sin VITE_PUBLIC_APP_URL (ausente o vacía) usa el origen de la página', async () => {
    vi.stubEnv('VITE_PUBLIC_APP_URL', undefined)
    expect((await loadEnv()).publicAppUrl).toBe(window.location.origin)

    vi.stubEnv('VITE_PUBLIC_APP_URL', '   ')
    expect((await loadEnv()).publicAppUrl).toBe(window.location.origin)
  })

  it('con la variable configurada la usa, sin la barra final', async () => {
    vi.stubEnv('VITE_PUBLIC_APP_URL', 'https://sciem.umss.edu.bo//')

    expect((await loadEnv()).publicAppUrl).toBe('https://sciem.umss.edu.bo')
  })
})
