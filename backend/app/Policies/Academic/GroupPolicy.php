<?php

namespace App\Policies\Academic;

use App\Models\Group;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Acceso a un grupo académico: solo lo opera el docente que lo dicta.
 *
 * El listado de grupos del par no pasa por aquí: sigue abierto a todos los docentes.
 */
class GroupPolicy
{
    /**
     * Sin autenticación real no hay usuario en sesión, así que el parámetro es opcional y el
     * Controller entrega el id del docente actuante: authorize('view', [$group, $teacherId]).
     */
    public function view(?User $user, Group $group, string $teacherId): Response
    {
        return $this->allowOnlyOwner($group, $teacherId, 'Solo el docente que dicta el grupo puede ver su detalle.');
    }

    /**
     * Lectura del grupo y de su nómina: el docente que lo dicta o un auxiliar incorporado a él.
     *
     * `$linkedAssistant` lo resuelve el Controller con AssistantGroupService (la Policy no consulta datos).
     * `view` sigue siendo solo del docente: exámenes y auxiliares del grupo no se abren al auxiliar.
     */
    public function read(?User $user, Group $group, string $userId, bool $linkedAssistant = false): Response
    {
        if ($linkedAssistant) {
            return Response::allow();
        }

        return $this->allowOnlyOwner($group, $userId, 'Solo el docente que dicta el grupo puede ver su detalle.');
    }

    public function update(?User $user, Group $group, string $teacherId): Response
    {
        return $this->allowOnlyOwner($group, $teacherId, 'Solo el docente que dicta el grupo puede modificarlo.');
    }

    /** HU-21: cargar la nómina de estudiantes del grupo. */
    public function manageRoster(?User $user, Group $group, string $teacherId): Response
    {
        return $this->allowOnlyOwner(
            $group,
            $teacherId,
            'Solo el docente que dicta el grupo puede cargar su nómina.'
        );
    }

    private function allowOnlyOwner(Group $group, string $teacherId, string $denyMessage): Response
    {
        if ((string) $group->id_usuario_docente === $teacherId) {
            return Response::allow();
        }

        return Response::deny($denyMessage);
    }
}
