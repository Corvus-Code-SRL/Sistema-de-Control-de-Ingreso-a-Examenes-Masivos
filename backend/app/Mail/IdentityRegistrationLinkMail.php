<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * Correo con el enlace personal de registro de identidad (HU-070 → HU-069).
 *
 * Sin imágenes ni recursos externos: el enlace es el único dato sensible y no debe salir hacia otros sitios.
 */
class IdentityRegistrationLinkMail extends Mailable
{
    use Queueable;

    public string $studentName;

    public string $url;

    public string $expiresAt;

    public function __construct(string $studentName, string $url, string $expiresAt)
    {
        $this->studentName = $studentName;
        $this->url = $url;
        $this->expiresAt = $expiresAt;
    }

    public function build(): self
    {
        return $this->subject('SCIEM · Registre su identidad para el control de ingreso')
            ->view('emails.identity-registration-link')
            ->text('emails.identity-registration-link-text');
    }
}
