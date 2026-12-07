/** Preferencias locales del cronómetro (HU-038). Sin almacenamiento disponible se usan los valores por defecto. */
const PREFIX = 'sciem-timer/'
const MAX_DISMISSED = 50

function read(key: string): string | null {
  try { return localStorage.getItem(PREFIX + key) } catch { return null }
}

function write(key: string, value: string): void {
  try { localStorage.setItem(PREFIX + key, value) } catch { /* Almacenamiento no disponible. */ }
}

export const readChosenExam = () => read('chosen')
export const saveChosenExam = (examId: number) => write('chosen', String(examId))

export const readCardCollapsed = () => read('collapsed') === '1'
export const saveCardCollapsed = (collapsed: boolean) => write('collapsed', collapsed ? '1' : '0')

export function readDismissedTimers(): string[] {
  try {
    const stored: unknown = JSON.parse(read('dismissed') ?? '[]')
    return Array.isArray(stored) ? stored.filter((item): item is string => typeof item === 'string') : []
  } catch {
    return []
  }
}

export const saveDismissedTimers = (keys: string[]) => write('dismissed', JSON.stringify(keys.slice(-MAX_DISMISSED)))
