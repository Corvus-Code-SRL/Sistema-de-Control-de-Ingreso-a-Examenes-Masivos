<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mapea public.evidencia_reporte: cada archivo de evidencia de un reporte de estudiante.
 *
 * @property int $id_evidencia
 * @property int $id_reporte_est
 * @property string $ruta relativa al disco privado, siempre dentro de evidencias/
 * @property int $orden de 1 a 3
 * @property \Carbon\Carbon $created_at
 */
class ReportEvidence extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'evidencia_reporte';

    protected $primaryKey = 'id_evidencia';

    protected $casts = [
        'id_reporte_est' => 'int',
        'orden' => 'int',
        'created_at' => 'datetime',
    ];

    protected $fillable = [
        'id_reporte_est',
        'ruta',
        'orden',
    ];
}
