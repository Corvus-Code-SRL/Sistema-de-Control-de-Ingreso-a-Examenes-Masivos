<?php

namespace App\Models;

use App\Support\FaultTypeContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mapea public.tipo_falta.
 *
 * @property int $id_falta
 * @property string $nombre
 * @property string|null $descripcion
 * @property string $contexto
 * @property bool $activo
 * @property bool $es_otra
 */
class IncidentType extends Model
{
    protected $table = 'tipo_falta';
    protected $primaryKey = 'id_falta';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'descripcion',
        'contexto',
        'activo',
        'es_otra',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'es_otra' => 'boolean',
    ];

    /** Los que se pueden elegir al reportar en ese momento: activos, del contexto o de ambos. */
    public function scopeAvailableIn(Builder $query, string $context): Builder
    {
        return $query->where('activo', true)->whereIn('contexto', [$context, FaultTypeContext::BOTH]);
    }

    public function studentReports(): HasMany
    {
        return $this->hasMany(StudentReport::class, 'id_tipo_falta', 'id_falta');
    }

    public function applicantReports(): HasMany
    {
        return $this->hasMany(ApplicantReport::class, 'id_tipo_falta', 'id_falta');
    }
}
