<?php

namespace App\Http\Resources\Reports\Academic;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * HU-063: una incidencia del reporte, tal como la arma IncidentsReportService.
 */
class IncidentsReportResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'origen' => $this->resource['origen'],
            'id' => $this->resource['id'],
            'fecha' => $this->resource['fecha'],
            'cod_sis' => $this->resource['cod_sis'],
            'estudiante' => $this->resource['estudiante'],
            'carrera' => $this->resource['carrera'],
            'examen' => $this->resource['examen'],
            'tipo' => $this->resource['tipo'],
            'estado' => $this->resource['estado'],
            'estado_etiqueta' => $this->resource['estado_etiqueta'],
        ];
    }
}
