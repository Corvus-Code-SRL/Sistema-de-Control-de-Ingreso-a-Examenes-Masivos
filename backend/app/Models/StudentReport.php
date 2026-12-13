<?php

namespace App\Models;

use App\Models\Scopes\ActiveRiskRecordScope;
use App\Support\ReportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Mapea public.reporte_estudiante.
 *
 * @property int $id_reporte_est
 * @property int $id_estudiante
 * @property int $id_examen
 * @property int $id_tipo_falta
 * @property string $id_usuario_reportante
 * @property string|null $descripcion
 * @property string|null $evidencia_url nulo junto con evidencia_public_id: hay evidencia completa o ninguna
 * @property string|null $evidencia_public_id
 * @property int|null $id_intento intento de ingreso que originó el reporte; un intento origina como máximo uno
 * @property \Carbon\Carbon $fecha_reporte
 * @property string $estado
 * @property \Carbon\Carbon|null $fecha_revision
 * @property string|null $observacion_revision
 * @property string|null $id_usuario_revisor
 */
class StudentReport extends Model
{
    protected $table = 'reporte_estudiante';
    protected $primaryKey = 'id_reporte_est';
    public $timestamps = false;

    protected $casts = [
        'id_estudiante' => 'int',
        'id_examen' => 'int',
        'id_tipo_falta' => 'int',
        'id_intento' => 'int',
        'id_ambiente_hecho' => 'int',
        'retiro_examen' => 'boolean',
        'id_usuario_reportante' => 'string',
        'fecha_reporte' => 'datetime',
        'fecha_revision' => 'datetime',
        'id_usuario_revisor' => 'string'
    ];

    protected $fillable = [
        'id_estudiante',
        'id_examen',
        'id_tipo_falta',
        'id_intento',
        'origen',
        'id_ambiente_hecho',
        'retiro_examen',
        'id_usuario_reportante',
        'descripcion',
        'evidencia_url',
        'evidencia_public_id',
        'fecha_reporte',
        'estado',
        'fecha_revision',
        'observacion_revision',
        'id_usuario_revisor'
    ];

    public function evidences(): HasMany
    {
        return $this->hasMany(ReportEvidence::class, 'id_reporte_est', 'id_reporte_est')->orderBy('orden');
    }

    /**
     * Rutas de la evidencia por número de orden. Un reporte sin filas en evidencia_reporte (anterior a la tabla
     * o sembrado a mano) tiene como mucho la de evidencia_public_id.
     *
     * @return array<int, string>
     */
    public function evidencePaths(): array
    {
        $paths = $this->evidences->pluck('ruta', 'orden')->all();

        if ($paths !== []) {
            return $paths;
        }

        return $this->evidencia_public_id === null ? [] : [1 => $this->evidencia_public_id];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'id_estudiante', 'id_estudiante');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'id_examen', 'id_examen');
    }

    public function incidentType(): BelongsTo
    {
        return $this->belongsTo(IncidentType::class, 'id_tipo_falta', 'id_falta');
    }

    public function entryAttempt(): BelongsTo
    {
        return $this->belongsTo(EntryAttempt::class, 'id_intento', 'id_intento');
    }

    public function incidentRoom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'id_ambiente_hecho', 'id_ambiente');
    }

    public function userReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario_revisor', 'id_usuario');
    }

    public function userReporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario_reportante', 'id_usuario');
    }

    /** @deprecated Usar riskCenter(); colección de cero o una fila. */
    public function riskCenters(): HasMany
    {
        return $this->hasMany(RiskCenter::class, 'id_reporte_est', 'id_reporte_est');
    }

    /** Un reporte puede tener como máximo una entrada en la central (UNIQUE); solo cuenta si sigue activa. */
    public function riskCenter(): HasOne
    {
        return $this->hasOne(RiskCenter::class, 'id_reporte_est', 'id_reporte_est');
    }

    /** La entrada de la central de este reporte si fue rectificada (retirada de la Central, HU-062). */
    public function voidedRiskCenter(): HasOne
    {
        return $this->hasOne(RiskCenter::class, 'id_reporte_est', 'id_reporte_est')
            ->withoutGlobalScope(ActiveRiskRecordScope::class)
            ->whereNotNull('central_riesgo.rectificado_en');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('estado', ReportStatus::PENDING);
    }
}
