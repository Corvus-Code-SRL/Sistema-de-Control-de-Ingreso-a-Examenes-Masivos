import { useEffect, useState } from 'react'
import { DoorOpen } from 'lucide-react'
import { AppShell } from '@/components/layout/AppShell'
import { DataPagination } from '@/components/common/DataPagination'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Card } from '@/components/ui/card'
import { ClassroomForm } from '../components/ClassroomForm'
import { useClassrooms } from '../hooks/useClassrooms'
import type { Classroom } from '../types/classroom.types'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'

const HEAD_CLASS = 'px-4 py-3 text-left font-medium h-auto whitespace-normal sm:px-6'
const CELL_CLASS = 'px-4 py-4 whitespace-normal sm:px-6'

/**
 * Registrar ambiente: formulario y catálogo paginado.
 *
 * La tarjeta del formulario mide lo que mide su contenido (`items-start`): no se estira con la lista, que crece
 * con los datos. La página la pagina el servidor; una página que dejó de existir vuelve a la última.
 */
export function ClassroomsPage() {
  const [page, setPage] = useState(1)
  const { data, status, error, reload } = useClassrooms(page)
  const [successMessage, setSuccessMessage] = useState<string | null>(null)
  const { classrooms } = data

  useEffect(() => {
    if (status === 'success' && classrooms.length === 0 && page > 1) {
      setPage(Math.max(1, data.totalPages))
    }
  }, [status, classrooms.length, page, data.totalPages])

  function handleCreated(classroom: Classroom) {
    setSuccessMessage(`El ambiente "${classroom.nro_aula}" fue registrado correctamente.`)

    // El catálogo va en orden alfabético: se vuelve a la primera página y se recarga desde el servidor.
    if (page === 1) reload()
    else setPage(1)
  }

  return (
    <AppShell
      mobileTitle="Ambientes"
      breadcrumbs={[{ label: 'Administración' }, { label: 'Ambientes' }]}
    >
      <PageHeader
        title="Registrar ambiente"
        subtitle="Incorpora un nuevo ambiente al catálogo institucional."
      />

      <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,420px)_minmax(0,1fr)]">
        <Card className="p-4 sm:p-6">
          <div className="mb-5">
            <h2 className="text-lg font-semibold">Nuevo ambiente</h2>
            <p className="mt-1 text-sm text-muted-foreground">
              Completa los datos requeridos para registrar el ambiente.
            </p>
          </div>

          {successMessage && (
            <Alert role="status" className="mb-5">
              <AlertDescription>{successMessage}</AlertDescription>
            </Alert>
          )}

          <ClassroomForm onCreated={handleCreated} />
        </Card>

        <Card className="overflow-hidden p-0" aria-busy={status === 'loading'}>
          <div className="border-b px-4 py-5 sm:px-6">
            <h2 className="text-lg font-semibold">Catálogo de ambientes</h2>
            <p className="mt-1 text-sm text-muted-foreground">
              Ambientes registrados y disponibles en el sistema.
            </p>
          </div>

          {status === 'loading' && classrooms.length === 0 && <LoadingState rows={5} label="Cargando ambientes" />}

          {status === 'error' && error && <ErrorState error={error} onRetry={reload} />}

          {status === 'success' && classrooms.length === 0 && page === 1 && (
            <EmptyState
              icon={DoorOpen}
              title="Aún no hay ambientes registrados"
              description="El catálogo institucional todavía no contiene ambientes."
            />
          )}

          {status !== 'error' && classrooms.length > 0 && (
            <>
              <div className="overflow-x-auto">
                <Table>
                  <TableHeader className="border-b bg-muted/40">
                    <TableRow>
                      <TableHead className={HEAD_CLASS}>Ambiente</TableHead>
                      <TableHead className={HEAD_CLASS}>Capacidad</TableHead>
                      <TableHead className={HEAD_CLASS}>Ubicación</TableHead>
                      <TableHead className={HEAD_CLASS}>Estado</TableHead>
                    </TableRow>
                  </TableHeader>

                  <TableBody>
                    {classrooms.map((classroom) => (
                      <TableRow key={classroom.id_ambiente} className="border-b last:border-b-0">
                        <TableCell className={`${CELL_CLASS} font-medium`}>{classroom.nro_aula}</TableCell>
                        <TableCell className={CELL_CLASS}>{classroom.capacidad}</TableCell>
                        <TableCell className={CELL_CLASS}>{classroom.ubicacion}</TableCell>
                        <TableCell className={CELL_CLASS}>
                          <Badge variant={classroom.activo ? 'default' : 'secondary'}>
                            {classroom.activo ? 'Activo' : 'Inactivo'}
                          </Badge>
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>

              <DataPagination
                page={data.page}
                perPage={data.perPage}
                total={data.total}
                totalPages={data.totalPages}
                onPageChange={setPage}
                itemLabel="ambientes"
                summaryPrefix=""
                disabled={status === 'loading'}
              />
            </>
          )}
        </Card>
      </div>
    </AppShell>
  )
}
