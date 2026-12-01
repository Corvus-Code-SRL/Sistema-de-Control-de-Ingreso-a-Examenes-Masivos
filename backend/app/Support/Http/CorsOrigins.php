<?php

namespace App\Support\Http;

use InvalidArgumentException;

/**
 * Orígenes que pueden llamar a la API desde otro origen (config/cors.php).
 *
 * Salen de SCIEM_CORS_ORIGENES (lista separada por comas); si no se define, solo el frontend
 * (SCIEM_FRONTEND_URL). Cada origen se devuelve sin espacios ni barra final, que es como el navegador lo envía
 * en la cabecera Origin.
 */
final class CorsOrigins
{
    /**
     * @param  string|null  $origins      valor de SCIEM_CORS_ORIGENES
     * @param  string       $frontendUrl  valor de SCIEM_FRONTEND_URL, por defecto de la lista
     * @return array<int, string>
     */
    public static function parse(?string $origins, string $frontendUrl): array
    {
        $items = trim((string) $origins) === '' ? [$frontendUrl] : explode(',', (string) $origins);

        $normalized = array_map(static fn (string $origin): string => rtrim(trim($origin), '/'), $items);

        if (in_array('*', $normalized, true)) {
            throw new InvalidArgumentException('SCIEM_CORS_ORIGENES debe listar orígenes explícitos; no admite *.');
        }

        return array_values(array_unique(array_filter($normalized, 'strlen')));
    }
}
