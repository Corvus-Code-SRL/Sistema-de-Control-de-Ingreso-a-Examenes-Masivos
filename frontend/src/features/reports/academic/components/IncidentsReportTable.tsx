import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import type { IncidentRecord } from '../types/incidentsReport.types'
import { IncidentStateBadge } from './IncidentStateBadge'

/** Incidencias en escritorio. En pantalla el tipo va en una columna; el PDF agrupa por tipo. */
export function IncidentsReportTable({ records }: { records: IncidentRecord[] }) {
  return (
    <Table>
      <TableHeader>
        <TableRow>
          <TableHead className="sciem-overline text-muted-foreground">Fecha y hora</TableHead>
          <TableHead className="sciem-overline text-muted-foreground">Código SIS</TableHead>
          <TableHead className="sciem-overline text-muted-foreground">Estudiante</TableHead>
          <TableHead className="sciem-overline text-muted-foreground">Carrera</TableHead>
          <TableHead className="sciem-overline text-muted-foreground">Examen</TableHead>
          <TableHead className="sciem-overline text-muted-foreground">Tipo</TableHead>
          <TableHead className="sciem-overline text-muted-foreground">Estado</TableHead>
        </TableRow>
      </TableHeader>

      <TableBody>
        {records.map((record) => (
          <TableRow key={`${record.origen}-${record.id}`}>
            <TableCell className="sciem-tnum whitespace-nowrap">{record.fecha}</TableCell>
            <TableCell className="sciem-tnum text-muted-foreground">{record.cod_sis}</TableCell>
            <TableCell className="font-medium">{record.estudiante}</TableCell>
            <TableCell>{record.carrera ?? '—'}</TableCell>
            <TableCell className="max-w-56 truncate" title={record.examen}>
              {record.examen}
            </TableCell>
            <TableCell>{record.tipo}</TableCell>
            <TableCell>
              <IncidentStateBadge state={record.estado} label={record.estado_etiqueta} />
            </TableCell>
          </TableRow>
        ))}
      </TableBody>
    </Table>
  )
}
