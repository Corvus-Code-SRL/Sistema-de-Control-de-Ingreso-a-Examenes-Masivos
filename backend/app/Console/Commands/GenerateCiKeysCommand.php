<?php

namespace App\Console\Commands;

use App\Support\Identity\CiKeyring;
use Illuminate\Console\Command;

/**
 * Genera las dos claves del CI y las muestra. No escribe el .env: se copian a mano, una sola vez, en el
 * .env del servidor. Cada entorno tiene las suyas.
 */
class GenerateCiKeysCommand extends Command
{
    protected $signature = 'sciem:claves-ci';

    protected $description = 'Genera las claves del CI: SCIEM_CI_HMAC_CLAVE y SCIEM_CI_CIFRADO_CLAVE';

    public function handle(): int
    {
        $this->line('SCIEM_CI_HMAC_CLAVE=' . CiKeyring::generate());
        $this->line('SCIEM_CI_CIFRADO_CLAVE=' . CiKeyring::generate());
        $this->warn('Cópielas al .env de este entorno. Si cambia una clave ya usada, los CI guardados dejan de servir.');

        return self::SUCCESS;
    }
}
