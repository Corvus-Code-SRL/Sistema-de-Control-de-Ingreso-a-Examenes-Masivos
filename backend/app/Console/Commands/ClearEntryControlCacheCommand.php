<?php

namespace App\Console\Commands;

use App\Support\Cache\EntryControlCacheCleaner;
use Illuminate\Console\Command;
use Throwable;

/**
 * Paso del despliegue: borra los snapshots del control de ingreso que dejó la versión anterior en Redis
 * (docs: deployment/docker/PRODUCCION.md). Termina con código 1 si Redis no responde; el script de
 * despliegue lo trata como aviso y no como error.
 */
class ClearEntryControlCacheCommand extends Command
{
    protected $signature = 'sciem:limpiar-control-ingreso';

    protected $description = 'Borra de Redis las claves entry-control:* (snapshots del control de ingreso)';

    public function handle(EntryControlCacheCleaner $cleaner): int
    {
        if (! $cleaner->supported()) {
            $this->info('El almacén del control de ingreso no es Redis: no hay nada que limpiar.');

            return self::SUCCESS;
        }

        try {
            $deleted = $cleaner->clear();
        } catch (Throwable $exception) {
            // Solo la clase del error: el mensaje de una conexión fallida podría incluir datos del entorno.
            $this->error('No se pudo limpiar el control de ingreso en Redis (' . get_class($exception) . ').');

            return self::FAILURE;
        }

        $this->info("Control de ingreso limpiado en Redis: {$deleted} clave(s) eliminada(s).");

        return self::SUCCESS;
    }
}
