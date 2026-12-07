import { Link } from 'react-router-dom'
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
import { roleLockedMessage } from '../lib/accountRoles'
import { canChangeStatus } from '../lib/accountStatus'
import { accountFullName, type UserAccount } from '../types/users.types'
import { RoleBadge } from './RoleBadge'
import { TemporaryAccountSummary } from './TemporaryAccountSummary'

interface RoleAccountsTableProps {
  accounts: UserAccount[]
  currentUserId: string | null
  /** Pide confirmar la habilitación o deshabilitación de la cuenta. */
  onChangeStatus: (account: UserAccount) => void
}

/**
 * Cuentas con su rol vigente, en tabla para escritorio y en tarjetas para móvil.
 *
 * Cada fila tiene una sola acción: «Modificar rol» o, si la cuenta no tiene ninguno, «Asignar rol».
 * En una cuenta de docente invitado o de auxiliar temporal el botón está deshabilitado: su rol no se cambia.
 * Junto a él, «Deshabilitar» o «Habilitar» la cuenta (no en la propia ni en las de auxiliar temporal).
 */
export function RoleAccountsTable({ accounts, currentUserId, onChangeStatus }: RoleAccountsTableProps) {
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
                  {account.temporal && (
                    <div className="mt-1">
                      <TemporaryAccountSummary info={account.temporal} />
                    </div>
                  )}
                </TableCell>
                <TableCell className="font-mono">{account.cod_sis}</TableCell>
                <TableCell className="max-w-64 truncate" title={account.correo}>
                  {account.correo}
                </TableCell>
                <TableCell>
                  <RoleBadge role={account.rol} showTemporary />
                </TableCell>
                <TableCell className="text-right">
                  <div className="flex items-center justify-end gap-2">
                    <StatusButton account={account} currentUserId={currentUserId} onChangeStatus={onChangeStatus} />
                    <AccountAction account={account} scope="tabla" />
                  </div>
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
            {account.temporal && <TemporaryAccountSummary info={account.temporal} />}
            <div className="flex flex-wrap items-center gap-2">
              <StatusButton account={account} currentUserId={currentUserId} onChangeStatus={onChangeStatus} />
              <AccountAction account={account} scope="lista" />
            </div>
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

interface StatusButtonProps {
  account: UserAccount
  currentUserId: string | null
  onChangeStatus: (account: UserAccount) => void
}

function StatusButton({ account, currentUserId, onChangeStatus }: StatusButtonProps) {
  if (!canChangeStatus(account, currentUserId)) return null

  const disabling = account.estado === 'ACTIVO'
  const label = disabling ? 'Deshabilitar' : 'Habilitar'

  return (
    <Button
      type="button"
      variant="outline"
      size="sm"
      aria-label={`${label} cuenta de ${accountFullName(account)}`}
      onClick={() => onChangeStatus(account)}
    >
      {label}
    </Button>
  )
}

function AccountAction({ account, scope }: { account: UserAccount; scope: 'tabla' | 'lista' }) {
  const name = accountFullName(account)
  const label = account.rol ? 'Modificar rol' : 'Asignar rol'

  const lockedMessage = roleLockedMessage(account)

  if (lockedMessage !== null) {
    const noticeId = `rol-bloqueado-${scope}-${account.id_usuario}`

    // Un botón deshabilitado no recibe el foco: el aviso se ancla a un contenedor que sí lo recibe.
    return (
      <div className="flex md:justify-end">
        <Tooltip>
          <TooltipTrigger asChild>
            <span tabIndex={0} aria-describedby={noticeId} className="inline-flex rounded-lg">
              <Button
                size="sm"
                disabled
                aria-label={`${label} de ${name}`}
                aria-describedby={noticeId}
                className="disabled:bg-muted disabled:text-muted-foreground disabled:opacity-100"
              >
                {label}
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
      <Button variant={account.rol ? 'default' : 'warning'} size="sm" asChild>
        <Link to={`/cuentas/${account.id_usuario}`} aria-label={`${label} de ${name}`}>
          {label}
        </Link>
      </Button>
    </div>
  )
}
