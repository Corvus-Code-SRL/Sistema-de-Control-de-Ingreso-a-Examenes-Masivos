<?php

namespace App\Console\Commands;

use App\Support\Identity\CiKeyring;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Verificación previa al deploy: comprueba que las dos claves del CI estén en el .env de este entorno y sean
 * válidas. Termina con código 1 y el motivo si no lo están (docs/security/ci-cifrado.md).
 */
class VerifyCiKeysCommand extends Command
{
    protected $signature = 'sciem:verificar-claves-ci';

    protected $description = 'Verifica que SCIEM_CI_HMAC_CLAVE y SCIEM_CI_CIFRADO_CLAVE estén configuradas y sean válidas';

    public function handle(CiKeyring $keys): int
    {
        try {
            $keys->assertUsable();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Las claves del CI están configuradas y son válidas.');

        return self::SUCCESS;
    }
}
