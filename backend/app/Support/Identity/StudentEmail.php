<?php

namespace App\Support\Identity;

use App\Support\SisCode;

/**
 * Correo de destino del enlace de registro de identidad (HU-070).
 *
 * El correo institucional del estudiante si la nómina lo trajo; si no, su código SIS normalizado con el
 * dominio de config('sciem.registro_identidad.dominio_correo'). No se guarda: se arma al enviar y al mostrar.
 */
final class StudentEmail
{
    public static function for(?string $institutionalEmail, string $codSis, string $domain): string
    {
        $email = trim((string) $institutionalEmail);

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            return mb_strtolower($email);
        }

        return mb_strtolower(SisCode::normalize($codSis)) . '@' . ltrim($domain, '@');
    }
}
