<?php

namespace App\Support;

/**
 * Cuentas de sistema: firman la bitácora de las automatizaciones (seeders, scheduler) y no
 * pertenecen a ninguna persona, así que nunca pueden iniciar sesión, sea cual sea su rol.
 *
 * Se identifican por el código listado en config('sciem.cuentas_sistema'), no por su id: en los
 * datos de prueba el Administrador ADM0001 comparte id con la cuenta de sistema y sí debe poder
 * ingresar. La cuenta que siembra UserSeeder (SEEDED_CODE) está siempre en la lista;
 * SCIEM_CUENTAS_SISTEMA solo agrega otras (p. ej. ADM0000X).
 */
final class SystemAccounts
{
    /** Código de la cuenta de sistema que siembra UserSeeder. */
    public const SEEDED_CODE = '000000000';

    public static function isSystemCode(string $code): bool
    {
        return in_array(SisCode::normalize($code), self::codes(), true);
    }

    /** @return array<int, string> Códigos normalizados de las cuentas de sistema. */
    public static function codes(): array
    {
        return array_map(
            [SisCode::class, 'normalize'],
            array_filter((array) config('sciem.cuentas_sistema', []), 'is_string')
        );
    }
}
