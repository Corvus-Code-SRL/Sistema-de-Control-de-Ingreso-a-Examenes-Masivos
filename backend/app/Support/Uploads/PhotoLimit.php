<?php

namespace App\Support\Uploads;

/**
 * Peso máximo de cada archivo que se sube como foto: evidencia de un reporte, foto de identidad e imagen del
 * rechazo de una rectificación. El valor vive en config('sciem.uploads.max_photo_kb'); el frontend repite el
 * predeterminado en src/config/uploads.ts y PhotoLimitTest revisa que coincidan.
 */
final class PhotoLimit
{
    public static function kilobytes(): int
    {
        return (int) config('sciem.uploads.max_photo_kb');
    }

    /** «9 MB», para los mensajes. */
    public static function label(): string
    {
        return str_replace('.', ',', (string) round(self::kilobytes() / 1024, 1)) . ' MB';
    }
}
