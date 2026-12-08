<?php

namespace App\Support\Storage;

use App\Support\CampusClock;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Fotos del registro de identidad (HU-069) en el disco privado `local` (storage/app/identidad/fotos).
 *
 * El nombre es aleatorio (no lleva SIS ni nombre) y el disco no se publica: no hay URL directa. Mostrar
 * la foto en la puerta será una ruta autenticada de HU-033 que la lea de aquí.
 */
class IdentityPhotoStorage
{
    public const DISK = 'local';
    public const DIRECTORY = 'identidad/fotos';

    /**
     * @param array{foto: string, miniatura: string} $photo
     * @return array{foto_ruta: string, foto_miniatura_ruta: string}
     */
    public function store(array $photo): array
    {
        $name = self::DIRECTORY . '/' . CampusClock::now()->format('Y') . '/' . bin2hex(random_bytes(20));
        $paths = ['foto_ruta' => $name . '.jpg', 'foto_miniatura_ruta' => $name . '_min.jpg'];

        Storage::disk(self::DISK)->put($paths['foto_ruta'], $photo['foto']);
        Storage::disk(self::DISK)->put($paths['foto_miniatura_ruta'], $photo['miniatura']);

        return $paths;
    }

    /** Borra sin fallar: un archivo huérfano no debe tumbar la respuesta al estudiante. */
    public function delete(array $paths): void
    {
        $paths = array_values(array_filter($paths, fn ($path) => is_string($path) && str_starts_with($path, self::DIRECTORY . '/')));

        if ($paths === []) {
            return;
        }

        try {
            Storage::disk(self::DISK)->delete($paths);
        } catch (Throwable $error) {
            report($error);
        }
    }
}
