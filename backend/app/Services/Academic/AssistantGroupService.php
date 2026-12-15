<?php

namespace App\Services\Academic;

use App\Models\Group;
use App\Models\SubjectCareer;
use App\Services\Security\UserRoleService;
use App\Support\RecordStatus;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Mis grupos» de solo lectura del Auxiliar: los grupos a los que está incorporado.
 *
 * Solo lee. Incorporar o quitar auxiliares es del docente (AssistantService).
 */
class AssistantGroupService
{
    private GroupService $groups;

    private SubjectCatalogService $subjectCatalog;

    private UserRoleService $roles;

    public function __construct(GroupService $groups, SubjectCatalogService $subjectCatalog, UserRoleService $roles)
    {
        $this->groups = $groups;
        $this->subjectCatalog = $subjectCatalog;
        $this->roles = $roles;
    }

    /**
     * ¿La cuenta es un auxiliar con la función assistant_groups y está incorporado (ACTIVO) al grupo?
     * Un Auxiliar temporal o un docente nunca lo son por esta vía.
     */
    public function isLinkedAssistant(Group $group, string $userId): bool
    {
        if (! $this->roles->canUse($userId, 'assistant_groups')) {
            return false;
        }

        return DB::table('grupo_auxiliar')
            ->where('id_grupo', $group->id_grupo)
            ->where('id_usuario', $userId)
            ->where('estado', RecordStatus::ACTIVE)
            ->exists();
    }

    /**
     * Grupos del auxiliar en el período vigente, cada uno con su par materia-carrera.
     *
     * Un grupo cuyo par ya no se ofrece o no está activo se omite, como en la lista del docente.
     *
     * @return array<int, array{group: Group, pair: SubjectCareer}>
     */
    public function listForAssistant(string $assistantId): array
    {
        $items = [];

        foreach ($this->groups->listGroupsForAssistant($assistantId) as $group) {
            try {
                $pair = $this->subjectCatalog->findOfferedPair(
                    (int) $group->id_carrera,
                    (int) $group->id_materia,
                    $assistantId
                );
            } catch (ModelNotFoundException | ValidationException $exception) {
                continue;
            }

            $items[] = ['group' => $group, 'pair' => $pair];
        }

        return $items;
    }
}
