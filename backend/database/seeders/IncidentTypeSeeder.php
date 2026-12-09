<?php

namespace Database\Seeders;

use App\Support\FaultTypeCatalog;
use Illuminate\Database\Seeder;

/**
 * Sincroniza public.tipo_falta con el catálogo oficial (App\Support\FaultTypeCatalog). Idempotente: inserta lo que
 * falta, corrige contexto y estado, y desactiva (nunca borra) lo que no está en la lista. Lo ejecuta `db:seed` en
 * cada despliegue.
 */
class IncidentTypeSeeder extends Seeder
{
    public function run()
    {
        FaultTypeCatalog::sync();
    }
}
