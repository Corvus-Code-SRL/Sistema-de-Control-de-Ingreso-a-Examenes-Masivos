import { CollaboratorInvitationStateBadge } from './CollaboratorInvitationStateBadge'
import { formatExamDate, formatSentAt, formatTimeRange } from '../lib/collaboratorFormat'
import type { SentInvitation } from '../types/collaborator.types'
import { Table, TableBody, TableCaption, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'

interface SentInvitationsTableProps {
  invitations: SentInvitation[]
}

/** Invitaciones enviadas: docente, examen, fecha de envío y estado de cada una. */
export function SentInvitationsTable({ invitations }: SentInvitationsTableProps) {
  return (
    <div className="overflow-x-auto rounded-xl border bg-card">
      <Table className="text-left">
        <TableCaption className="sr-only">Invitaciones enviadas</TableCaption>
        <TableHeader className="border-b bg-muted/40 text-xs text-muted-foreground">
          <TableRow className="border-b-0">
            <TableHead scope="col" className="px-3 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Docente</TableHead>
            <TableHead scope="col" className="px-3 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Examen</TableHead>
            <TableHead scope="col" className="px-3 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Fecha de envío</TableHead>
            <TableHead scope="col" className="px-3 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Agrega sus grupos</TableHead>
            <TableHead scope="col" className="px-3 py-2 font-medium h-auto whitespace-normal text-muted-foreground">Estado</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody className="divide-y">
          {invitations.map((invitation) => (
            <TableRow key={invitation.id_invitacion} className="border-b-0">
              <TableCell className="px-3 py-2.5 whitespace-normal">
                <p className="font-medium">{invitation.docente.nombre_completo}</p>
                {invitation.docente.cod_sis && (
                  <p className="text-xs text-muted-foreground">Código SIS {invitation.docente.cod_sis}</p>
                )}
              </TableCell>
              <TableCell className="px-3 py-2.5 whitespace-normal">
                <p className="font-medium">{invitation.examen.nombre_examen}</p>
                <p className="text-xs text-muted-foreground">
                  {[
                    invitation.examen.materia,
                    formatExamDate(invitation.examen.fecha),
                    formatTimeRange(invitation.examen.hora_inicio, invitation.examen.hora_fin),
                  ]
                    .filter(Boolean)
                    .join(' · ')}
                </p>
              </TableCell>
              <TableCell className="whitespace-nowrap px-3 py-2.5">{formatSentAt(invitation.fecha_invitacion)}</TableCell>
              <TableCell className="px-3 py-2.5 whitespace-normal">
                {invitation.permite_agregar_grupos ? (invitation.lista_por_grupo ? 'Sí · lista por grupo' : 'Sí') : 'No'}
              </TableCell>
              <TableCell className="px-3 py-2.5 whitespace-normal">
                <CollaboratorInvitationStateBadge state={invitation.estado} />
              </TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </div>
  )
}
