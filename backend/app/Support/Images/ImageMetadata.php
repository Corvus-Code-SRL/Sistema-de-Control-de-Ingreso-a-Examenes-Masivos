<?php

namespace App\Support\Images;

/**
 * Lee las marcas de un JPG o PNG sin decodificarlo: si lleva metadatos (EXIF, XMP, IPTC, texto) y con qué
 * calidad lo escribió GD.
 */
final class ImageMetadata
{
    /** APP1 (EXIF y XMP) y APP13 (IPTC). */
    private const JPEG_METADATA = [0xE1, 0xED];

    private const JPEG_COMMENT = 0xFE;

    private const JPEG_SCAN = 0xDA;

    private const PNG_METADATA = ['eXIf', 'tEXt', 'zTXt', 'iTXt'];

    /** @return array{metadata: bool, quality: int|null} quality: la que GD anota en los JPG que escribe */
    public static function read(string $path, int $type): array
    {
        $result = ['metadata' => false, 'quality' => null];
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return $result;
        }

        try {
            return $type === IMAGETYPE_JPEG ? self::jpeg($file, $result) : self::png($file, $result);
        } finally {
            fclose($file);
        }
    }

    /** @param resource $file */
    private static function jpeg($file, array $result): array
    {
        fseek($file, 2);

        while (strlen($head = (string) fread($file, 4)) === 4 && $head[0] === "\xFF") {
            $marker = ord($head[1]);
            $length = unpack('n', substr($head, 2))[1];

            if ($marker === self::JPEG_SCAN || $length < 2) {
                break;
            }

            if (in_array($marker, self::JPEG_METADATA, true)) {
                $result['metadata'] = true;
            }

            if ($marker === self::JPEG_COMMENT && $length > 2) {
                $comment = (string) fread($file, $length - 2);

                if (preg_match('/^CREATOR: gd-jpeg.*quality = (\d+)/s', $comment, $found)) {
                    $result['quality'] = (int) $found[1];
                }

                continue;
            }

            fseek($file, $length - 2, SEEK_CUR);
        }

        return $result;
    }

    /** @param resource $file */
    private static function png($file, array $result): array
    {
        fseek($file, 8);

        while (strlen($head = (string) fread($file, 8)) === 8) {
            $chunk = substr($head, 4);

            if (in_array($chunk, self::PNG_METADATA, true)) {
                $result['metadata'] = true;
            }

            if ($chunk === 'IEND') {
                break;
            }

            fseek($file, unpack('N', substr($head, 0, 4))[1] + 4, SEEK_CUR);
        }

        return $result;
    }
}
