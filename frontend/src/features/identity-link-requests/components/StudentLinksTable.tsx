import { cn } from '@/lib/utils'
import { STATE_CLASSES, STATE_LABELS, stateDetail } from '../lib/linkStates'
import type { RosterStudentLink } from '../types/identityLinkRequest.types'

/** CA-2 · CA-8: estado y correo de destino de cada estudiante, sin CI, fotos ni enlaces. */
export function StudentLinksTable({ students }: { students: RosterStudentLink[] }) {
  if (students.length === 0) {
    return <p className="p-4 text-sm text-muted-foreground">No hay estudiantes con este estado.</p>
  }

  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[720px] text-left text-sm">
        <thead className="border-b border-border text-xs text-muted-foreground">
          <tr>
            <th scope="col" className="px-4 py-2 font-medium">Código SIS</th>
            <th scope="col" className="px-4 py-2 font-medium">Estudiante</th>
            <th scope="col" className="px-4 py-2 font-medium">Correo de destino</th>
            <th scope="col" className="px-4 py-2 font-medium">Estado</th>
            <th scope="col" className="px-4 py-2 font-medium">Detalle</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {students.map((student) => (
            <tr key={student.id_estudiante}>
              <td className="px-4 py-2 tabular-nums text-foreground">{student.cod_sis}</td>
              <td className="px-4 py-2 text-foreground">{student.nombre_completo}</td>
              <td className="px-4 py-2 text-muted-foreground">{student.correo_destino}</td>
              <td className="px-4 py-2">
                <span className={cn('inline-flex rounded-full px-2 py-0.5 text-xs font-medium', STATE_CLASSES[student.estado])}>
                  {STATE_LABELS[student.estado]}
                </span>
              </td>
              <td className="px-4 py-2 text-xs text-muted-foreground">{stateDetail(student)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
