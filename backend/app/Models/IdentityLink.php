<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mapea public.enlace_registro_identidad (HU-070; HU-069 lo usa).
 *
 * @property int $id_enlace
 * @property int $id_estudiante
 * @property int $id_grupo
 * @property int $id_gestion_periodo período del grupo: un enlace abierto por estudiante y período
 * @property string $id_usuario_solicitante
 * @property string|null $token_hash SHA-256 del token de la URL; nunca el token
 * @property string $estado
 * @property int $intentos_envio
 * @property \Carbon\Carbon $fecha_solicitud
 * @property \Carbon\Carbon|null $fecha_envio
 * @property \Carbon\Carbon|null $vence_en
 * @property \Carbon\Carbon|null $fecha_uso
 */
class IdentityLink extends Model
{
    public const PENDING = 'PENDIENTE_ENVIO';
    public const SENT = 'ENVIADO';
    public const SEND_ERROR = 'ERROR_ENVIO';
    /** El envío se cortó: no se sabe si el correo salió. No se reenvía solo. */
    public const NEEDS_REVIEW = 'REQUIERE_REVISION';
    public const USED = 'USADO';
    public const EXPIRED = 'VENCIDO';
    public const REVOKED = 'REVOCADO';

    /** Estados en los que el estudiante todavía no tiene su enlace resuelto (índice parcial único). */
    public const OPEN = [self::PENDING, self::SENT, self::SEND_ERROR, self::NEEDS_REVIEW];

    protected $table = 'enlace_registro_identidad';
    protected $primaryKey = 'id_enlace';
    public $timestamps = false;

    protected $fillable = [
        'id_estudiante',
        'id_grupo',
        'id_gestion_periodo',
        'id_usuario_solicitante',
        'estado',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'id_gestion_periodo' => 'integer',
        'intentos_envio' => 'integer',
        'fecha_solicitud' => 'datetime',
        'fecha_envio' => 'datetime',
        'vence_en' => 'datetime',
        'fecha_uso' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'id_estudiante', 'id_estudiante');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'id_grupo', 'id_grupo');
    }
}
