<?php

namespace App\Support\Identity;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Cifrado reversible del CI (RNF de CI cifrado): AES-256-GCM con su propia clave (SCIEM_CI_CIFRADO_CLAVE),
 * distinta de la del HMAC y de APP_KEY.
 *
 * Existe porque el sistema muestra el CI registrado después de una comparación que coincide en el control de
 * ingreso, y en la Central de Riesgo. Para comparar se usa siempre la huella (CiFingerprint), nunca el
 * descifrado. Quien descifra decide si puede mostrar el dato; esta clase no lo sabe.
 */
final class CiCipher
{
    private const CIPHER = 'aes-256-gcm';

    private CiKeyring $keys;

    private ?Encrypter $encrypter = null;

    public function __construct(CiKeyring $keys)
    {
        $this->keys = $keys;
    }

    /** Texto cifrado (base64, con su nonce y su etiqueta de autenticidad) del CI en su forma canónica. */
    public function encrypt(CiNumber $ci): string
    {
        return $this->encrypter()->encryptString($ci->canonical());
    }

    /** CI en su forma canónica. Lanza RuntimeException si el texto fue alterado o la clave cambió. */
    public function decrypt(string $payload): string
    {
        try {
            return $this->encrypter()->decryptString($payload);
        } catch (DecryptException $error) {
            throw new RuntimeException('No se pudo descifrar el CI: el dato fue alterado o la clave cambió.', 0, $error);
        }
    }

    private function encrypter(): Encrypter
    {
        return $this->encrypter ??= new Encrypter($this->keys->cipherKey(), self::CIPHER);
    }
}
