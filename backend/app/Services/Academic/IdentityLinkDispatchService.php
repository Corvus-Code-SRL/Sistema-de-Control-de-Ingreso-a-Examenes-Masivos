<?php

namespace App\Services\Academic;

use App\Mail\IdentityRegistrationLinkMail;
use App\Models\IdentityLink;
use App\Models\Student;
use App\Support\Identity\IdentityToken;
use App\Support\Identity\StudentEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envía por lotes los enlaces que quedaron «En cola» (HU-070). Lo corre el planificador cada minuto.
 *
 * Para cada enlace: genera el token (solo guarda su SHA-256), fija la vigencia de 7 días desde ese momento
 * y manda el correo. «Enviado» significa que el servidor de correo lo aceptó, no que el estudiante lo leyó.
 *
 * - Respeta correos_por_minuto y correos_por_dia (el día de La Paz) para no superar el límite de Gmail.
 * - Si el servidor de correo rechaza el envío: ERROR_ENVIO. El docente decide si lo reenvía.
 * - Si el proceso se corta después de generar el token, no se sabe si el correo salió: pasado
 *   revision_minutos el enlace queda REQUIERE_REVISION y no se reenvía solo.
 *
 * No escribe bitácora: no la hace ninguna persona (como RectificationExpiryService). La solicitud del docente
 * sí quedó registrada.
 */
class IdentityLinkDispatchService
{
    /** @return array{enviados: int, errores: int, en_revision: int} */
    public function dispatchBatch(): array
    {
        $review = $this->markInterrupted();
        $limit = $this->remainingQuota();
        $sent = 0;
        $failed = 0;

        for ($i = 0; $i < $limit; $i++) {
            $claimed = $this->claimNext();

            if ($claimed === null) {
                break;
            }

            if ($this->send($claimed['link'], $claimed['token'])) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return ['enviados' => $sent, 'errores' => $failed, 'en_revision' => $review];
    }

    /** Enlaces con token que nunca terminaron de enviarse: no se sabe si el correo salió. */
    private function markInterrupted(): int
    {
        return IdentityLink::query()
            ->where('estado', IdentityLink::PENDING)
            ->whereNotNull('token_hash')
            ->where('fecha_envio', '<', now()->subMinutes((int) config('sciem.registro_identidad.revision_minutos', 10)))
            ->update(['estado' => IdentityLink::NEEDS_REVIEW]);
    }

    /** Cuántos correos se pueden mandar en esta corrida sin pasar el tope por minuto ni el del día. */
    private function remainingQuota(): int
    {
        $timezone = (string) config('sciem.zona_horaria', 'America/La_Paz');
        $startOfDay = Carbon::now($timezone)->startOfDay()->utc();

        $sentToday = IdentityLink::query()
            ->whereNotNull('fecha_envio')
            ->where('fecha_envio', '>=', $startOfDay)
            ->count();

        $perDay = max(0, (int) config('sciem.registro_identidad.correos_por_dia', 200) - $sentToday);

        return min(max(0, (int) config('sciem.registro_identidad.correos_por_minuto', 3)), $perDay);
    }

    /**
     * Toma el enlace en cola más antiguo y le asigna token y vigencia, en su propia transacción. SKIP LOCKED
     * evita que dos planificadores tomen el mismo.
     *
     * @return array{link: IdentityLink, token: string}|null
     */
    private function claimNext(): ?array
    {
        return DB::transaction(function (): ?array {
            /** @var IdentityLink|null $link */
            $link = IdentityLink::query()
                ->where('estado', IdentityLink::PENDING)
                ->whereNull('token_hash')
                ->orderBy('fecha_solicitud')
                ->orderBy('id_enlace')
                ->lock('for update skip locked')
                ->first();

            if ($link === null) {
                return null;
            }

            $generated = IdentityToken::generate();
            $now = now();

            $link->token_hash = $generated['hash'];
            $link->fecha_envio = $now;
            $link->vence_en = $now->copy()->addDays((int) config('sciem.registro_identidad.enlace_dias', 7));
            $link->intentos_envio = $link->intentos_envio + 1;
            $link->save();

            return ['link' => $link, 'token' => $generated['token']];
        });
    }

    private function send(IdentityLink $link, string $token): bool
    {
        $student = Student::query()
            ->select(['id_estudiante', 'cod_sis', 'nombre', 'apellido_paterno', 'apellido_materno', 'correo_institucional'])
            ->find($link->id_estudiante);

        $state = IdentityLink::SEND_ERROR;

        if ($student !== null) {
            try {
                Mail::to(StudentEmail::for(
                    $student->correo_institucional,
                    $student->cod_sis,
                    (string) config('sciem.registro_identidad.dominio_correo')
                ))->send(new IdentityRegistrationLinkMail(
                    $student->nombre_completo,
                    config('sciem.registro_identidad.frontend_url') . '/registro-identidad/' . $token,
                    $link->vence_en->copy()->setTimezone((string) config('sciem.zona_horaria'))->format('d/m/Y H:i')
                ));
                $state = IdentityLink::SENT;
            } catch (Throwable $error) {
                // El mensaje del transporte puede traer la dirección del estudiante o partes del enlace: no se
                // registra. Solo el id del enlace y la clase del error.
                Log::warning('HU-070: no se pudo enviar el enlace de registro de identidad', [
                    'id_enlace' => $link->id_enlace,
                    'error' => $error::class,
                ]);
            }
        }

        // Solo si nadie lo revocó mientras salía el correo.
        IdentityLink::query()
            ->where('id_enlace', $link->id_enlace)
            ->where('estado', IdentityLink::PENDING)
            ->update(['estado' => $state]);

        return $state === IdentityLink::SENT;
    }
}
