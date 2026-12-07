import { useState } from 'react'
import { DoorOpen } from 'lucide-react'
import { AppShell } from '@/components/layout/AppShell'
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

export function ClassroomsPage() {
  const { classrooms, status, error, reload } = useClassrooms()
  const [successMessage, setSuccessMessage] = useState<string | null>(null)

  function handleCreated(classroom: Classroom) {
    setSuccessMessage(`El ambiente "${classroom.nro_aula}" fue registrado correctamente.`)

    reload()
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

      <div className="grid gap-6 lg:grid-cols-[minmax(0,420px)_minmax(0,1fr)]">
        <Card className="p-6">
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

          <ClassroomForm
            onCreated={(classroom) => {
              handleCreated(classroom)
            }}
          />
        </Card>

        <Card className="overflow-hidden p-0">
          <div className="border-b px-6 py-5">
            <h2 className="text-lg font-semibold">Catálogo de ambientes</h2>
            <p className="mt-1 text-sm text-muted-foreground">
              Ambientes registrados y disponibles en el sistema.
            </p>
          </div>

          {status === 'loading' && <LoadingState rows={5} label="Cargando ambientes" />}

          {status === 'error' && error && <ErrorState error={error} onRetry={reload} />}

          {status === 'success' && classrooms.length === 0 && (
            <EmptyState
              icon={DoorOpen}
              title="Aún no hay ambientes registrados"
              description="El catálogo institucional todavía no contiene ambientes."
            />
          )}

          {status === 'success' && classrooms.length > 0 && (
            <div className="overflow-x-auto">
              <Table>
                <TableHeader className="border-b bg-muted/40">
                  <TableRow>
                    <TableHead className="px-6 py-3 text-left font-medium h-auto whitespace-normal">Ambiente</TableHead>
                    <TableHead className="px-6 py-3 text-left font-medium h-auto whitespace-normal">Capacidad</TableHead>
                    <TableHead className="px-6 py-3 text-left font-medium h-auto whitespace-normal">Ubicación</TableHead>
                    <TableHead className="px-6 py-3 text-left font-medium h-auto whitespace-normal">Estado</TableHead>
                  </TableRow>
                </TableHeader>

                <TableBody>
                  {classrooms.map((classroom) => (
                    <TableRow key={classroom.id_ambiente} className="border-b last:border-b-0">
                      <TableCell className="px-6 py-4 font-medium whitespace-normal">{classroom.nro_aula}</TableCell>

                      <TableCell className="px-6 py-4 whitespace-normal">{classroom.capacidad}</TableCell>

                      <TableCell className="px-6 py-4 whitespace-normal">{classroom.ubicacion}</TableCell>

                      <TableCell className="px-6 py-4 whitespace-normal">
                        <Badge variant={classroom.activo ? 'default' : 'secondary'}>
                          {classroom.activo ? 'Activo' : 'Inactivo'}
                        </Badge>
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
        </Card>
      </div>
    </AppShell>
  )
}
