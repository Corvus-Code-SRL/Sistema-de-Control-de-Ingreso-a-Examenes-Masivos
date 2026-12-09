<?php

namespace App\Services\Incidents;

use App\Models\IncidentType;
use Illuminate\Database\Eloquent\Collection;

/**
 * Consulta el catálogo de tipos de falta que comparten los reportes de estudiantes y de postulantes.
 */
class FaultTypeService
{
    /**
     * Con contexto, solo los que se pueden elegir al reportar. Sin él, todos (incluidos los inactivos), para que los
     * filtros de reportes y de la Central de Riesgo encuentren los registros antiguos. «Otra falta» va al final.
     */
    public function list(?string $context = null): Collection
    {
        return IncidentType::query()
            ->when($context !== null, fn ($query) => $query->availableIn($context))
            ->orderBy('es_otra')
            ->orderBy('nombre')
            ->get();
    }
}
