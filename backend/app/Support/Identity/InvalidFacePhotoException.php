<?php

namespace App\Support\Identity;

use InvalidArgumentException;

/**
 * El archivo no es una foto que se pueda usar: no es JPG ni PNG real, es demasiado chico o demasiado
 * grande en píxeles. El mensaje ya es el que ve el estudiante junto al campo.
 */
class InvalidFacePhotoException extends InvalidArgumentException
{
}
