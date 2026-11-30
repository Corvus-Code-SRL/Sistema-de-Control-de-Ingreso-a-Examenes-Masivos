<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mapea public.identidad_estudiante (HU-069): el CI y la foto de un estudiante en un período.
 *
 * @property int $id_identidad
 * @property int $id_estudiante
 * @property int $id_gestion_periodo
 * @property int $id_enlace
 * @property string $ci_cifrado CI cifrado (CiCipher); nunca se serializa
 * @property string $ci_hmac huella del CI (CiFingerprint); nunca se serializa
 * @property string $foto_ruta ruta en el disco privado; nunca se serializa
 * @property string $foto_miniatura_ruta ruta en el disco privado; nunca se serializa
 * @property \Carbon\Carbon $fecha_envio
 */
class StudentIdentity extends Model
{
    protected $table = 'identidad_estudiante';
    protected $primaryKey = 'id_identidad';
    public $timestamps = false;

    protected $fillable = [
        'id_estudiante',
        'id_gestion_periodo',
        'id_enlace',
    ];

    protected $hidden = ['ci_cifrado', 'ci_hmac', 'foto_ruta', 'foto_miniatura_ruta'];

    protected $casts = [
        'id_gestion_periodo' => 'integer',
        'fecha_envio' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'id_estudiante', 'id_estudiante');
    }
}
