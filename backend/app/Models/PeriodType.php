<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mapea public.periodo: catálogo fijo de tipos de período (0 Anual, 1 Semestre 1, 2 Semestre 2,
 * 3 Verano, 4 Invierno). `codigo` es el número con el que la UMSS escribe el período («1/2026»).
 *
 * El período concreto de una gestión (1/2026) es Period, que mapea gestion_periodo.
 *
 * @property int $id_periodo
 * @property int $codigo
 * @property string $nombre
 * @property int|null $mes_inicio
 * @property int|null $dia_inicio
 * @property int|null $mes_fin
 * @property int|null $dia_fin
 */
class PeriodType extends Model
{
    protected $table = 'periodo';
    protected $primaryKey = 'id_periodo';
    public $timestamps = false;

    protected $casts = [
        'codigo' => 'int',
        'mes_inicio' => 'int',
        'dia_inicio' => 'int',
        'mes_fin' => 'int',
        'dia_fin' => 'int',
    ];

    protected $fillable = [
        'codigo',
        'nombre',
        'mes_inicio',
        'dia_inicio',
        'mes_fin',
        'dia_fin',
    ];

    public function periods(): HasMany
    {
        return $this->hasMany(Period::class, 'id_periodo', 'id_periodo');
    }
}
