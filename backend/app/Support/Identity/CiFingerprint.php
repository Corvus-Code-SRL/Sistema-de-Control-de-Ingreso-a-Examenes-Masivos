<?php

namespace App\Support\Identity;

/**
 * Huella del CI (RNF de CI cifrado): HMAC-SHA-256 con su propia clave (SCIEM_CI_HMAC_CLAVE).
 *
 * Sirve para la igualdad exacta: saber si el CI que presenta alguien en la puerta es el que registró, sin
 * descifrar nada. No se busca por prefijos. Con la huella no se puede leer el número, y sin la clave probar
 * todos los CI posibles contra ella no sirve.
 *
 * Cambiar la clave invalida todas las huellas guardadas (ver docs/security/ci-cifrado.md).
 */
final class CiFingerprint
{
    /** Resultados de check(), los que verá la puerta. */
    public const COINCIDE = 'COINCIDE';
    public const NO_COINCIDE = 'NO_COINCIDE';
    public const NO_REGISTRADO = 'NO_REGISTRADO';

    private CiKeyring $keys;

    public function __construct(CiKeyring $keys)
    {
        $this->keys = $keys;
    }

    /** Huella en hexadecimal (64 caracteres) de un CI ya normalizado. */
    public function of(CiNumber $ci): string
    {
        return hash_hmac('sha256', $ci->canonical(), $this->keys->hmacKey());
    }

    /** Huella de un CI escrito a mano; null si no cumple el formato (no se puede buscar por él). */
    public function ofText(string $text): ?string
    {
        $ci = CiNumber::tryFromString($text);

        return $ci === null ? null : $this->of($ci);
    }

    /** Compara en tiempo constante el CI presentado con la huella guardada. */
    public function matches(CiNumber $ci, string $storedFingerprint): bool
    {
        return hash_equals($storedFingerprint, $this->of($ci));
    }

    /** NO_REGISTRADO si no hay huella; si no, COINCIDE o NO_COINCIDE. Nunca devuelve el CI guardado. */
    public function check(?string $storedFingerprint, CiNumber $presented): string
    {
        if ($storedFingerprint === null || $storedFingerprint === '') {
            return self::NO_REGISTRADO;
        }

        return $this->matches($presented, $storedFingerprint) ? self::COINCIDE : self::NO_COINCIDE;
    }
}
