import { useEffect } from 'react'
import { SearchX, Users } from 'lucide-react'
import { DataPagination } from '@/components/common/DataPagination'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { cn } from '@/lib/utils'
import { AccountFilters } from '../components/AccountFilters'
import { PasswordResetAccountsTable } from '../components/PasswordResetAccountsTable'
import { PasswordResetDialog } from '../components/PasswordResetDialog'
import { TemporaryPasswordDialog } from '../components/TemporaryPasswordDialog'
import { useAccountFilters } from '../hooks/useAccountFilters'
import { usePasswordReset } from '../hooks/usePasswordReset'
import { useRoles } from '../hooks/useRoles'
import { useUserAccounts } from '../hooks/useUserAccounts'
import { WITHOUT_ROLE_FILTER } from '../types/users.types'

/**
 * Restablecer contraseña: el Administrador entrega una contraseña temporal a quien olvidó la suya.
 *
 * Búsqueda, rol, estado y página viven en la URL y los resuelve el servidor, igual que en el resto de «Cuentas y
 * roles». La contraseña temporal se muestra una sola vez y la persona debe cambiarla al ingresar.
 */
export function RestablecerContrasenaPage() {
  const { filters, searchInput, setSearchInput, setRole, setStatus, setPage, clear, hasActiveFilters } =
    useAccountFilters()
  const roles = useRoles()
  const { accounts, isStale, status, error, reload } = useUserAccounts(filters)
  const reset = usePasswordReset()

  const settled = accounts !== null && !isStale && status !== 'error'

  // Un rol que ya no existe en el catálogo no filtra nada útil: se quita sin avisar.
  useEffect(() => {
    if (
      roles.status === 'success' &&
      filters.rol !== null &&
      filters.rol !== WITHOUT_ROLE_FILTER &&
      !roles.data?.some((role) => String(role.id_rol) === filters.rol)
    ) {
      setRole(null, true)
    }
  }, [roles.status, roles.data, filters.rol, setRole])

  // Una página fuera de rango (por ejemplo, tras filtrar) vuelve a la última que existe.
  useEffect(() => {
    if (settled && accounts.accounts.length === 0 && filters.page > 1) {
      setPage(Math.max(1, accounts.totalPages), true)
    }
  }, [settled, accounts, filters.page, setPage])

  const hasRows = accounts !== null && accounts.accounts.length > 0 && status !== 'error'
  const correctingPage = settled && accounts.accounts.length === 0 && filters.page > 1

  return (
    <AppShell
      mobileTitle="Restablecer contraseña"
      breadcrumbs={[{ label: 'Administración' }, { label: 'Restablecer contraseña' }]}
    >
      <PageHeader
        title="Restablecer contraseña"
        subtitle="Genere una contraseña temporal para una cuenta que olvidó la suya. Deberá cambiarla al ingresar."
      />

      <div className="space-y-4">
        <AccountFilters
          searchInput={searchInput}
          onSearchChange={setSearchInput}
          role={filters.rol}
          roles={roles.data ?? []}
          rolesUnavailable={roles.status === 'error'}
          onRoleChange={(role) => setRole(role)}
          status={filters.estado}
          onStatusChange={setStatus}
        />

        <Card className="overflow-hidden p-0" aria-busy={status === 'loading' || isStale}>
          {accounts === null && status === 'loading' && <LoadingState rows={5} label="Cargando cuentas" />}

          {status === 'error' && error && <ErrorState error={error} onRetry={reload} />}

          {correctingPage && <LoadingState rows={5} label="Cargando cuentas" />}

          {settled && accounts.accounts.length === 0 && !correctingPage && hasActiveFilters && (
            <EmptyState
              icon={SearchX}
              title="Ninguna cuenta coincide"
              description="Pruebe con otro nombre o código, o cambie los filtros de rol o de estado."
              action={
                <Button variant="outline" size="sm" onClick={clear}>
                  Limpiar filtros
                </Button>
              }
            />
          )}

          {settled && accounts.accounts.length === 0 && !correctingPage && !hasActiveFilters && (
            <EmptyState
              icon={Users}
              title="Aún no hay cuentas registradas"
              description="Registre una cuenta para poder restablecer su contraseña."
            />
          )}

          {hasRows && (
            <div className={cn(isStale && 'opacity-60 transition-opacity')}>
              <PasswordResetAccountsTable
                accounts={accounts.accounts}
                currentUserId={accounts.currentUserId}
                onReset={reset.ask}
              />

              <DataPagination
                page={accounts.page}
                perPage={accounts.perPage}
                total={accounts.total}
                totalPages={accounts.totalPages}
                onPageChange={(next) => setPage(next)}
                itemLabel="cuentas"
                summaryPrefix=""
                disabled={isStale}
              />
            </div>
          )}
        </Card>
      </div>

      <PasswordResetDialog
        account={reset.pending}
        busy={reset.busy}
        error={reset.error}
        onCancel={reset.dismiss}
        onConfirm={() => void reset.confirm()}
      />
      <TemporaryPasswordDialog result={reset.result} onClose={reset.closeResult} />
    </AppShell>
  )
}
