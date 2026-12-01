<?php

namespace App\Support\Identity;

/**
 * Forma canónica del CI de un estudiante: el único lugar que decide cómo se escribe.
 *
 * El CI se usa solo para comprobar en la puerta si coincide con el registrado. Para que esa
 * comparación no falle sin avisar, el registro (HU-069) y la puerta (HU-033, HU-037) normalizan
 * aquí, una vez:
 *
 * - número: solo dígitos; se conservan los ceros a la izquierda.
 * - complemento (opcional): letras y dígitos, en mayúsculas, hasta 2 caracteres.
 * - número y complemento suman a lo sumo 12 caracteres.
 *
 * La forma canónica une las dos partes con un guion («7894561-1B»). Sin el guion, «7894561» + «1B»
 * y «78945611» + «B» darían el mismo texto y la misma huella.
 */
final class CiNumber
{
    public const MAX_LENGTH = 12;

    public const MAX_COMPLEMENT_LENGTH = 2;

    private string $number;

    private ?string $complement;

    private function __construct(string $number, ?string $complement)
    {
        $this->number = $number;
        $this->complement = $complement;
    }

    /**
     * Valida y normaliza. Lanza InvalidCiException con el motivo si no cumple el formato.
     */
    public static function fromParts(string $number, ?string $complement = null): self
    {
        $number = self::clean($number);
        $complement = $complement === null ? '' : mb_strtoupper(self::clean($complement));

        if ($number === '') {
            throw new InvalidCiException(InvalidCiException::EMPTY);
        }

        if (preg_match('/^[0-9]+$/', $number) !== 1) {
            throw new InvalidCiException(InvalidCiException::NUMBER_FORMAT);
        }

        if ($complement !== '' && preg_match('/^[0-9A-Z]{1,' . self::MAX_COMPLEMENT_LENGTH . '}$/', $complement) !== 1) {
            throw new InvalidCiException(InvalidCiException::COMPLEMENT_FORMAT);
        }

        if (strlen($number) + strlen($complement) > self::MAX_LENGTH) {
            throw new InvalidCiException(InvalidCiException::TOO_LONG);
        }

        return new self($number, $complement === '' ? null : $complement);
    }

    /**
     * Interpreta el CI escrito en un solo campo («7894561», «7894561-1B», «7894561B»).
     *
     * Aquí el guion sí cuenta: separa el complemento. Sin guion, el complemento son las letras finales
     * (un complemento que empieza con dígito exige el guion, porque si no se confunde con el número).
     * Lanza InvalidCiException con el motivo si no cumple el formato.
     */
    public static function fromString(string $text): self
    {
        $text = (string) preg_replace('/[\s\p{Z}]+/u', '', $text);

        if (strpos($text, '-') !== false) {
            $parts = array_values(array_filter(explode('-', $text), fn (string $part): bool => $part !== ''));

            if (count($parts) > 2) {
                throw new InvalidCiException(InvalidCiException::NUMBER_FORMAT);
            }

            return self::fromParts($parts[0] ?? '', $parts[1] ?? null);
        }

        if (preg_match('/^([0-9]+)([A-Za-z][A-Za-z0-9]?)$/', $text, $matches) === 1) {
            return self::fromParts($matches[1], $matches[2]);
        }

        return self::fromParts($text);
    }

    /** Igual que fromString(), pero devuelve null si el formato no es válido. */
    public static function tryFromString(string $text): ?self
    {
        try {
            return self::fromString($text);
        } catch (InvalidCiException $exception) {
            return null;
        }
    }

    public function canonical(): string
    {
        return $this->complement === null ? $this->number : $this->number . '-' . $this->complement;
    }

    public function number(): string
    {
        return $this->number;
    }

    public function complement(): ?string
    {
        return $this->complement;
    }

    /** Quita espacios (también el duro de Excel o del teclado del celular) y guiones sueltos. */
    private static function clean(string $value): string
    {
        return (string) preg_replace('/[\s\p{Z}\-]+/u', '', $value);
    }
}
