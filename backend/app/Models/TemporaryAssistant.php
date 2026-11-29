<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mapea public.auxiliar_temporal: el perfil de una cuenta de auxiliar temporal (HU-067).
 *
 * Una fila por cuenta. No guarda el vencimiento: lo calcula TemporaryAssistantLifetime con la fecha del examen.
 * `fecha_fin` y `motivo_fin` quedan nulos mientras la cuenta no se cierre.
 *
 * @property string $id_usuario
 * @property int $id_examen
 * @property string $ci_hmac huella del CI (CiFingerprint); nunca se serializa ni se muestra
 * @property string|null $telefono
 * @property \Carbon\Carbon|null $fecha_fin
 * @property string|null $motivo_fin
 */
class TemporaryAssistant extends Model
{
    public const END_DEACTIVATED = 'DESACTIVADO';
    public const END_EXPIRED = 'VENCIDO';
    public const END_EXAM_CANCELLED = 'EXAMEN_CANCELADO';

    protected $table = 'auxiliar_temporal';
    protected $primaryKey = 'id_usuario';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $casts = [
        'id_usuario' => 'string',
        'id_examen' => 'integer',
        'fecha_fin' => 'datetime',
    ];

    protected $hidden = ['ci_hmac'];

    protected $fillable = [
        'id_usuario',
        'id_examen',
        'ci_hmac',
        'telefono',
        'fecha_fin',
        'motivo_fin',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id_usuario');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'id_examen', 'id_examen');
    }

    public function isClosed(): bool
    {
        return $this->fecha_fin !== null;
    }
}
