import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip'
import { RESET_PASSWORD_LABEL, resetPasswordButtonLabel, resetPasswordLockedMessage } from '../lib/passwordReset'
import { accountFullName, type UserAccount } from '../types/users.types'
import { RoleBadge } from './RoleBadge'

interface PasswordResetAccountsTableProps {
  accounts: UserAccount[]
  currentUserId: string | null
  /** Pide confirmar el restablecimiento de la contraseña de la cuenta. */
  onReset: (account: UserAccount) => void
}

/**
 * Cuentas para restablecer su contraseña, en tabla para escritorio y en tarjetas para móvil.
 *
 * Cada fila tiene una sola acción, «Restablecer contraseña». En la cuenta propia, en una de auxiliar temporal o en
 * una deshabilitada el botón está deshabilitado y explica por qué.
 */
export function PasswordResetAccountsTable({ accounts, currentUserId, onReset }: PasswordResetAccountsTableProps) {
  return (
    <TooltipProvider>
      <div className="hidden md:block">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="sciem-overline text-muted-foreground">Nombre</TableHead>
              <TableHead className="sciem-overline text-muted-foreground">Código SIS / INV</TableHead>
              <TableHead className="sciem-overline text-muted-foreground">Correo</TableHead>
              <TableHead className="sciem-overline text-muted-foreground">Rol activo</TableHead>
              <TableHead className="text-right">
                <span className="sr-only">Acción</span>
              </TableHead>
            </TableRow>
          </TableHeader>

          <TableBody>
            {accounts.map((account) => (
              <TableRow key={account.id_usuario}>
                <TableCell>
                  <AccountName account={account} isOwn={account.id_usuario === currentUserId} />
                </TableCell>
                <TableCell className="font-mono">{account.cod_sis}</TableCell>
                <TableCell className="max-w-64 truncate" title={account.correo}>
                  {account.correo}
                </TableCell>
                <TableCell>
                  <RoleBadge role={account.rol} showTemporary />
                </TableCell>
                <TableCell className="text-right">
                  <ResetAction account={account} currentUserId={currentUserId} onReset={onReset} scope="tabla" />
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <ul className="divide-y divide-border-soft md:hidden">
        {accounts.map((account) => (
          <li key={account.id_usuario} className="flex flex-col gap-3 p-4">
            <div className="flex items-start justify-between gap-3">
              <AccountName account={account} isOwn={account.id_usuario === currentUserId} />
              <RoleBadge role={account.rol} showTemporary />
            </div>
            <p className="font-mono text-sm text-muted-foreground">{account.cod_sis}</p>
            <p className="break-all text-sm text-muted-foreground">{account.correo}</p>
            <ResetAction account={account} currentUserId={currentUserId} onReset={onReset} scope="lista" />
          </li>
        ))}
      </ul>
    </TooltipProvider>
  )
}

function AccountName({ account, isOwn }: { account: UserAccount; isOwn: boolean }) {
  return (
    <span className="flex min-w-0 flex-wrap items-center gap-2 font-semibold text-foreground">
      {accountFullName(account)}
      {isOwn && <Badge variant="info">Su cuenta</Badge>}
      {account.estado === 'INACTIVO' && <Badge className="bg-bg-app text-dis-text">Deshabilitada</Badge>}
    </span>
  )
}

interface ResetActionProps {
  account: UserAccount
  currentUserId: string | null
  onReset: (account: UserAccount) => void
  scope: 'tabla' | 'lista'
}

function ResetAction({ account, currentUserId, onReset, scope }: ResetActionProps) {
  const label = resetPasswordButtonLabel(accountFullName(account))
  const lockedMessage = resetPasswordLockedMessage(account, currentUserId)

  if (lockedMessage !== null) {
    const noticeId = `contrasenia-bloqueada-${scope}-${account.id_usuario}`

    // Un botón deshabilitado no recibe el foco: el aviso se ancla a un contenedor que sí lo recibe.
    return (
      <div className="flex md:justify-end">
        <Tooltip>
          <TooltipTrigger asChild>
            <span tabIndex={0} aria-describedby={noticeId} className="inline-flex rounded-lg">
              <Button
                size="sm"
                disabled
                aria-label={label}
                aria-describedby={noticeId}
                className="disabled:bg-muted disabled:text-muted-foreground disabled:opacity-100"
              >
                {RESET_PASSWORD_LABEL}
              </Button>
            </span>
          </TooltipTrigger>
          <TooltipContent>{lockedMessage}</TooltipContent>
        </Tooltip>
        <span id={noticeId} className="sr-only">
          {lockedMessage}
        </span>
      </div>
    )
  }

  return (
    <div className="flex md:justify-end">
      <Button type="button" size="sm" aria-label={label} onClick={() => onReset(account)}>
        {RESET_PASSWORD_LABEL}
      </Button>
    </div>
  )
}
