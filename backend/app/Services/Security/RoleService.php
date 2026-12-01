<?php

namespace App\Services\Security;

use App\Models\Role;
use App\Support\RecordStatus;
use Illuminate\Database\Eloquent\Collection;

/**
 * Catálogo de roles que el Administrador puede asignar (todos menos el de auxiliar temporal).
 */
class RoleService
{
    public function listAssignableRoles(): Collection
    {
        return Role::query()
            ->where('estado', RecordStatus::ACTIVE)
            // Lo asigna el sistema al crear la cuenta del auxiliar temporal; el Administrador no lo ofrece.
            ->where('nombre_rol', '!=', Role::AUXILIAR_TEMPORAL)
            ->orderBy('id_rol')
            ->get();
    }
}
