import { WifiOff } from 'lucide-react'
import { Alert } from '@/components/ui/alert'
import { useOnlineStatus } from '@/hooks/useOnlineStatus'
import { NETWORK_MESSAGES } from '@/lib/networkMessages'

/**
 * Franja de «Sin conexión» bajo la barra superior. Ocupa su propio lugar (empuja el contenido) y queda
 * fija al desplazarse; con conexión no dibuja nada.
 */
export function ConnectionStatus() {
  if (useOnlineStatus()) return null

  return (
    <Alert
      variant="warning"
      role="status"
      className="sticky top-topbar z-20 shrink-0 rounded-none border-x-0 border-t-0 px-4 font-medium sm:px-6 print:hidden"
    >
      <WifiOff aria-hidden="true" />
      <p>{NETWORK_MESSAGES.offline}</p>
    </Alert>
  )
}
