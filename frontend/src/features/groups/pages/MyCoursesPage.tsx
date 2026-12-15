import { GraduationCap } from 'lucide-react'
import { Link } from 'react-router-dom'
import { AppShell } from '@/components/layout/AppShell'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { CourseCard } from '../components/CourseCard'
import { useGroupsReadOnly } from '../hooks/useGroupsReadOnly'
import { useMyCourses } from '../hooks/useMyCourses'

const SUBTITLE_TEACHER =
  'Sus grupos del período vigente en todas las carreras. Abra un grupo para ver su nómina, auxiliares y exámenes.'
const SUBTITLE_READ_ONLY =
  'Los grupos del período vigente donde está registrado como auxiliar. Abra uno para ver sus datos y su nómina.'
const EMPTY_TEACHER =
  'Sus grupos aparecen cuando usted dicta alguno en sus materias. Revise el catálogo para ver las materias a su cargo.'
const EMPTY_READ_ONLY = 'Sus grupos aparecen cuando un docente lo registra como auxiliar de su grupo.'

/**
 * Cursos del docente (artboards 2.1 y 2.2).
 *
 * Reúne sus grupos de todas las carreras y facultades, que es la vista que no
 * ofrece el catálogo: allí el recorrido empieza por la materia.
 */
export function MyCoursesPage() {
  const { courses, isLoading, isEmpty, error, reload } = useMyCourses()
  // El Auxiliar solo consulta: sin enlaces al catálogo de materias y con textos propios.
  const readOnly = useGroupsReadOnly()

  return (
    <AppShell
      mobileTitle="Mis grupos"
      mobileSubtitle={
        courses.length > 0
          ? `${courses.length} ${courses.length === 1 ? 'grupo' : 'grupos'}`
          : undefined
      }
      breadcrumbs={[{ label: readOnly ? 'Exámenes y grupos' : 'Gestión académica' }, { label: 'Mis grupos' }]}
    >
      <PageHeader
        title="Mis grupos"
        subtitle={
          readOnly ? SUBTITLE_READ_ONLY : SUBTITLE_TEACHER
        }
        actions={
          !readOnly && (
            <Button variant="outline" size="sm" asChild>
              <Link to="/materias">Ir a Materias</Link>
            </Button>
          )
        }
      />

      {isLoading && (
        <Card className="p-0">
          <LoadingState rows={4} label="Cargando sus grupos" />
        </Card>
      )}

      {!isLoading && error && (
        <Card className="p-0">
          <ErrorState error={error} onRetry={reload} />
        </Card>
      )}

      {!isLoading && !error && isEmpty && (
        <Card className="p-0">
          <EmptyState
            icon={GraduationCap}
            title="Aún no tiene grupos"
            description={readOnly ? EMPTY_READ_ONLY : EMPTY_TEACHER}
            action={
              !readOnly && (
                <Button variant="outline" size="sm" asChild>
                  <Link to="/materias">Ir a Materias</Link>
                </Button>
              )
            }
          />
        </Card>
      )}

      {!isLoading && !error && !isEmpty && (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {courses.map((course) => (
            <CourseCard key={course.group.id_grupo} course={course} />
          ))}
        </div>
      )}
    </AppShell>
  )
}
