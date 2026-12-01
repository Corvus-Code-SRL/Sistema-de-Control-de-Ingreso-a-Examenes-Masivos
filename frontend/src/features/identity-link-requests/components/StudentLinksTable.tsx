import { cn } from '@/lib/utils'
import { STATE_CLASSES, STATE_LABELS, stateDetail } from '../lib/linkStates'
import type { RosterStudentLink } from '../types/identityLinkRequest.types'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'

/** CA-2 · CA-8: estado y correo de destino de cada estudiante, sin CI, fotos ni enlaces. */
export function StudentLinksTable({ students }: { students: RosterStudentLink[] }) {
  if (students.length === 0) {
    return <p className="p-4 text-sm text-muted-foreground">No hay estudiantes con este estado.</p>
  }

  return (
    <Table className="min-w-[720px] text-left">
        <TableHeader className="border-b border-border text-xs text-muted-foreground">
          <TableRow className="border-b-0">
            <TableHead scope="col" className="px-4 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Código SIS</TableHead>
            <TableHead scope="col" className="px-4 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Estudiante</TableHead>
            <TableHead scope="col" className="px-4 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Correo de destino</TableHead>
            <TableHead scope="col" className="px-4 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Estado</TableHead>
            <TableHead scope="col" className="px-4 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Detalle</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody className="divide-y divide-border">
          {students.map((student) => (
            <TableRow key={student.id_estudiante} className="border-b-0">
              <TableCell className="px-4 py-2 tabular-nums text-foreground whitespace-normal">{student.cod_sis}</TableCell>
              <TableCell className="px-4 py-2 text-foreground whitespace-normal">{student.nombre_completo}</TableCell>
              <TableCell className="px-4 py-2 text-muted-foreground whitespace-normal">{student.correo_destino}</TableCell>
              <TableCell className="px-4 py-2 whitespace-normal">
                <span className={cn('inline-flex rounded-full px-2 py-0.5 text-xs font-medium', STATE_CLASSES[student.estado])}>
                  {STATE_LABELS[student.estado]}
                </span>
              </TableCell>
              <TableCell className="px-4 py-2 text-xs text-muted-foreground whitespace-normal">{stateDetail(student)}</TableCell>
            </TableRow>
          ))}
        </TableBody>
    </Table>
  )
}
