<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mapea public.estudiante_beneficio: un beneficio por estudiante y examen, con quien lo otorgó.
 *
 * @property int $id_beneficio
 * @property int $id_examen
 * @property int $id_estudiante
 * @property string $id_usuario_otorgante
 * @property \Carbon\Carbon $registrado_en
 */
class StudentBenefit extends Model
{
    protected $table = 'estudiante_beneficio';
    protected $primaryKey = 'id_beneficio';
    public $timestamps = false;

    protected $fillable = ['id_examen', 'id_estudiante', 'id_usuario_otorgante', 'registrado_en'];

    protected $casts = [
        'id_beneficio' => 'int',
        'id_examen' => 'int',
        'id_estudiante' => 'int',
        'registrado_en' => 'datetime',
    ];

    protected $dateFormat = 'Y-m-d H:i:sP';
}
