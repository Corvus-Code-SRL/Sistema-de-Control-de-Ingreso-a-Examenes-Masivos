<?php

namespace Database\Seeders\Demo;

use App\Mail\IdentityRegistrationLinkMail;
use App\Models\IdentityLink;
use App\Services\Academic\IdentityLinkDispatchService;
use App\Services\Academic\IdentityLinkRequestService;
use App\Services\Academic\IdentityRegistrationService;
use App\Support\Identity\CiNumber;
use App\Support\Identity\IdentityToken;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Enlaces de registro de identidad del grupo intro1 en todos sus estados, con IdentityLinkRequestService,
 * IdentityLinkDispatchService e IdentityRegistrationService:
 *
 * - Registrado (2): enlace enviado hace 9 días y usado al día siguiente con una silueta generada.
 * - Pendiente (1): enlace de hace 9 días que venció sin usarse.
 * - Enlace vigente (3), Error de envío (2): enviados ayer; el error sale de un servidor SMTP inexistente.
 * - Requiere revisión (1): escritura directa (token y fecha de envío de ayer sin correo), el estado que deja un
 *   envío cortado a mitad.
 * - En cola: el resto.
 *
 * El planificador manda los enlaces en cola: por eso --solo-hoy los vuelve a armar (rebuild).
 */
final class DemoIdentityLinksSeeder
{
    private DemoContext $context;
    private int $groupId;

    public function __construct(DemoContext $context, int $groupId)
    {
        $this->context = $context;
        $this->groupId = $groupId;
    }

    public function run(): void
    {
        $teacherId = $this->context->account('teacher')->id_usuario;
        $requests = app(IdentityLinkRequestService::class);
        $this->context->clock->run(
            $this->context->day('-9 days', '10:00'),
            fn () => $requests->request($this->groupId, $teacherId)
        );

        $alreadyRegistered = DB::table('identidad_estudiante')
            ->where('id_gestion_periodo', $this->context->currentPeriod->getKey())
            ->whereIn('id_estudiante', $this->context->groups[$this->groupId]['students'])
            ->exists();
        $old = $this->dispatch($this->context->day('-9 days', '10:01'), $alreadyRegistered ? 1 : 3, true);

        if (! $alreadyRegistered) {
            $this->register($old[0] ?? null, 0);
            $this->register($old[1] ?? null, 1);
        }

        $this->dispatch($this->context->day('-1 day', '09:00'), 3, true);
        $this->dispatch($this->context->day('-1 day', '09:01'), 2, false);
        $this->needsReview();
    }

    /** Borra los enlaces abiertos del grupo (no los usados) y los vuelve a armar. */
    public function rebuild(): void
    {
        DB::table('enlace_registro_identidad')
            ->where('id_grupo', $this->groupId)
            ->where('estado', '!=', IdentityLink::USED)
            ->delete();

        $this->run();
    }

    /**
     * Una corrida del envío con un tope de correos. Con $delivered los correos se capturan (Mail::fake); sin él,
     * van a un SMTP que no existe y quedan en «Error de envío».
     *
     * @return array<int, string> tokens de los enlaces enviados
     */
    private function dispatch(Carbon $moment, int $limit, bool $delivered): array
    {
        $mailer = Mail::getFacadeRoot();
        $config = config('mail.default');
        $quota = config('sciem.registro_identidad.correos_por_minuto');
        config(['sciem.registro_identidad.correos_por_minuto' => $limit]);

        if ($delivered) {
            Mail::fake();
        } else {
            config([
                'mail.mailers.demo_sin_servidor' => [
                    'transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 9, 'timeout' => 2,
                ],
                'mail.default' => 'demo_sin_servidor',
            ]);
        }

        try {
            $this->context->clock->run($moment, fn () => app(IdentityLinkDispatchService::class)->dispatchBatch());

            return $delivered
                ? Mail::sent(IdentityRegistrationLinkMail::class)->map(fn ($mail) => basename($mail->url))->all()
                : [];
        } finally {
            Mail::swap($mailer);
            config(['mail.default' => $config, 'sciem.registro_identidad.correos_por_minuto' => $quota]);
        }
    }

    private function register(?string $token, int $variant): void
    {
        if ($token === null) {
            return;
        }

        $link = IdentityLink::query()->where('token_hash', IdentityToken::hash($token))->firstOrFail();
        $ci = $this->context->students[(int) $link->id_estudiante]['ci'] ?? $this->context->pool->ci();
        $photo = (new DemoImages())->silhouettePath($variant);

        $moment = $this->context->day('-8 days', '19:2' . $variant);
        $this->context->clock->run($moment, function () use ($token, $ci, $photo) {
            app(IdentityRegistrationService::class)->register($token, CiNumber::fromString($ci), $photo);
        });
    }

    /** Escritura directa: un enlace en cola queda como si su envío se hubiera cortado ayer. */
    private function needsReview(): void
    {
        $link = IdentityLink::query()
            ->where('id_grupo', $this->groupId)
            ->where('estado', IdentityLink::PENDING)
            ->whereNull('token_hash')
            ->orderBy('id_enlace')
            ->first();

        if ($link === null) {
            $this->context->notes['revision'] = 'No quedó un enlace en cola para el caso «Requiere revisión».';

            return;
        }

        $sentAt = $this->context->day('-1 day', '09:02');
        DB::table('enlace_registro_identidad')->where('id_enlace', $link->id_enlace)->update([
            'token_hash' => IdentityToken::generate()['hash'],
            'fecha_envio' => $sentAt->toIso8601String(),
            'vence_en' => $sentAt->copy()->addDays((int) config('sciem.registro_identidad.enlace_dias', 7))
                ->toIso8601String(),
            'intentos_envio' => 1,
        ]);
    }
}
