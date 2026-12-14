<?php

namespace App\Support\Images;

/** Resultado de ImageCompressor: la imagen reducida, o por qué se conserva la original. */
final class CompressionResult
{
    public const COMPRESSED = 'comprimida';

    public const KEPT = 'conservada';

    public const UNREADABLE = 'ilegible';

    public string $status;

    public string $reason;

    public ?string $bytes;

    public ?string $extension;

    private function __construct(string $status, string $reason, ?string $bytes = null, ?string $extension = null)
    {
        $this->status = $status;
        $this->reason = $reason;
        $this->bytes = $bytes;
        $this->extension = $extension;
    }

    public static function compressed(string $bytes, string $extension): self
    {
        return new self(self::COMPRESSED, 'comprimida', $bytes, $extension);
    }

    public static function kept(string $reason): self
    {
        return new self(self::KEPT, $reason);
    }

    public static function unreadable(): self
    {
        return new self(self::UNREADABLE, 'no se pudo abrir la imagen');
    }

    public function isCompressed(): bool
    {
        return $this->status === self::COMPRESSED;
    }
}
