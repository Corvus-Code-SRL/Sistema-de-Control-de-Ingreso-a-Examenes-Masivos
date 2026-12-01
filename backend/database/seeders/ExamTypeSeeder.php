<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo mínimo de tipos de examen: uno por cada categoría con la que se puede crear un examen (REGULAR y
 * MESA). El valor ADMISION de public.categoria_examen sigue existiendo en la base por los registros
 * previos, pero ya no se siembra ni se ofrece: este seeder no borra filas existentes.
 *
 * Crear un examen nunca crea tipos: los toma de este catálogo según la categoría.
 */
class ExamTypeSeeder extends Seeder
{
    public function run()
    {
        $types = [
            ['nombre' => 'Regular',  'categoria' => 'REGULAR'],
            ['nombre' => 'Mesa',     'categoria' => 'MESA'],
        ];

        foreach ($types as $type) {
            DB::table('tipo_examen')->updateOrInsert(['nombre' => $type['nombre']], $type);
        }
    }
}
