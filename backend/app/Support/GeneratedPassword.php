<?php

namespace App\Support;

/**
 * Contraseña aleatoria para las cuentas que el sistema entrega a una persona (auxiliares temporales, HU-067).
 *
 * Usa un generador criptográfico y los símbolos de config('sciem.auxiliar_temporal.alfabeto_contrasenia'), sin los
 * que se confunden al leerlos. Nunca se guarda ni se registra en claro: quien la genera la hashea y la entrega una
 * sola vez.
 */
final class GeneratedPassword
{
    public static function make(?int $length = null, ?string $alphabet = null): string
    {
        $length = $length ?? (int) config('sciem.auxiliar_temporal.longitud_contrasenia');
        $alphabet = $alphabet ?? (string) config('sciem.auxiliar_temporal.alfabeto_contrasenia');
        $last = strlen($alphabet) - 1;
        $password = '';

        for ($position = 0; $position < $length; $position++) {
            $password .= $alphabet[random_int(0, $last)];
        }

        return $password;
    }
}
