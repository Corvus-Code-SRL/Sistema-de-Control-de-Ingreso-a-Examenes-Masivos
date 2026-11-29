<?php

namespace App\Support;

/**
 * Forma canónica del código SIS, común a usuario.cod_sis y estudiante.cod_sis.
 *
 * El SIS es la clave que une cuentas con filas de la nómina (por ejemplo, para impedir que
 * un estudiante sea habilitado como auxiliar de su propio examen): si cada lado lo
 * normalizara distinto, esa comparación fallaría sin avisar. Por eso se decide aquí, una vez.
 *
 * Solo recorta, pasa a mayúsculas y colapsa los espacios internos. No quita ceros a la
 * izquierda ni exige dígitos ni una longitud: conviven 5 dígitos (docentes), 9 dígitos
 * (auxiliares y estudiantes) y alfanuméricos (Administrador). Esas reglas, si existen, son
 * de cada flujo (p. ej. la carga de nómina) y se evalúan sobre el valor ya normalizado.
 */
final class SisCode
{
    /** Prefijo de los códigos de acceso de docentes invitados, que no tienen código SIS. */
    public const GUEST_PREFIX = 'INV';

    /** ¿Es el código de acceso de un docente invitado? Recibe el código ya normalizado. */
    public static function isGuest(string $code): bool
    {
        return strncmp($code, self::GUEST_PREFIX, strlen(self::GUEST_PREFIX)) === 0;
    }

    /**
     * ¿Es el código de acceso de un auxiliar temporal (HU-067)? Recibe el código ya normalizado. El prefijo
     * sale de config('sciem.auxiliar_temporal.prefijo').
     */
    public static function isTemporary(string $code): bool
    {
        $prefix = self::temporaryPrefix();

        return strncmp($code, $prefix, strlen($prefix)) === 0;
    }

    public static function temporaryPrefix(): string
    {
        return (string) config('sciem.auxiliar_temporal.prefijo');
    }

    public static function normalize(string $code): string
    {
        // \p{Z} cubre el espacio duro (U+00A0) que Excel deja en las celdas copiadas.
        $collapsed = preg_replace('/[\s\p{Z}]+/u', ' ', $code);

        return mb_strtoupper(trim($collapsed ?? $code, " \t\n\r\0\x0B"));
    }

    public static function normalizeNullable(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $normalized = self::normalize($code);

        return $normalized === '' ? null : $normalized;
    }
}
