<?php

namespace App\Services\Academic;

use App\Exceptions\Academic\IdentityLinkException;
use App\Models\IdentityLink;
use App\Models\Period;
use App\Models\Student;
use App\Models\StudentIdentity;
use App\Services\Security\AuditLogService;
use App\Support\Identity\CiCipher;
use App\Support\Identity\CiFingerprint;
use App\Support\Identity\CiNumber;
use App\Support\Identity\FacePhoto;
use App\Support\Identity\IdentityToken;
use App\Support\Storage\IdentityPhotoStorage;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Registro de identidad del estudiante desde su enlace personal (HU-069).
 *
 * El estudiante no tiene cuenta: lo identifica el token. El estudiante y el período salen del enlace guardado
 * (HU-070), nunca de lo que mande el navegador. Abrir el enlace (show) no lo gasta; registrar (register) guarda
 * una fila de identidad_estudiante y gasta el enlace en la misma transacción, con bloqueo de fila para que dos
 * envíos simultáneos no registren dos veces (CA-12).
 *
 * Volver a abrir un enlace usado (CA-11) muestra el CI y la foto en solo lectura solo si
 * sciem.registro_identidad.mostrar_registro_enviado está encendido; si no, solo «Registro ya completado».
 * Pendiente de decisión del líder (punto 2.1).
 *
 * Bitácora: el estudiante no tiene cuenta, así que la operación la firma el docente que pidió el enlace
 * (id_usuario_solicitante), con origen ENLACE_ESTUDIANTE.
 */
class IdentityRegistrationService
{
    public const REGISTERED = 'REGISTRADO';
    public const ALREADY_DONE = 'YA_COMPLETADO';

    public const LINK_VALID = 'VIGENTE';
    public const LINK_USED = 'USADO';
    public const LINK_EXPIRED = 'VENCIDO';

    public const AUDIT_ORIGIN = 'ENLACE_ESTUDIANTE';

    private CiFingerprint $fingerprint;

    private CiCipher $cipher;

    private FacePhoto $photos;

    private IdentityPhotoStorage $storage;

    private AuditLogService $audit;

    public function __construct(
        CiFingerprint $fingerprint,
        CiCipher $cipher,
        FacePhoto $photos,
        IdentityPhotoStorage $storage,
        AuditLogService $audit
    ) {
        $this->fingerprint = $fingerprint;
        $this->cipher = $cipher;
        $this->photos = $photos;
        $this->storage = $storage;
        $this->audit = $audit;
    }

    /**
     * Lo que ve el estudiante al abrir el enlace. Vigente: su nombre, SIS y período. Usado: nada, salvo que
     * esté encendido mostrar_registro_enviado (CA-11). Vencido: nada (CA-3).
     *
     * @return array<string, mixed>
     */
    public function show(string $token): array
    {
        $link = $this->findLink($token);

        if ($link->estado === IdentityLink::USED) {
            return $this->usedView($link);
        }

        if (! $this->isUsable($link)) {
            return ['estado' => self::LINK_EXPIRED];
        }

        return [
            'estado' => self::LINK_VALID,
            'estudiante' => $this->studentView($link->id_estudiante),
            'periodo' => $this->periodLabel($link->id_gestion_periodo),
            'vence_en' => $link->vence_en->toIso8601String(),
        ];
    }

    /**
     * Guarda el CI (cifrado y huella) y la foto del período, y gasta el enlace. Devuelve REGISTRADO, o
     * YA_COMPLETADO si el enlace ya se había usado o el estudiante ya se registró en el período: nunca
     * registra dos veces.
     *
     * @param string $photoPath archivo temporal de la foto subida
     */
    public function register(string $token, CiNumber $ci, string $photoPath): string
    {
        $link = $this->findLink($token);

        if ($link->estado === IdentityLink::USED) {
            return self::ALREADY_DONE;
        }

        if (! $this->isUsable($link)) {
            throw IdentityLinkException::expired();
        }

        // La foto se procesa y se guarda fuera de la transacción: no se tiene la fila bloqueada mientras GD trabaja.
        $paths = $this->storage->store($this->photos->process($photoPath));
        $secret = ['ci_cifrado' => $this->cipher->encrypt($ci), 'ci_hmac' => $this->fingerprint->of($ci)];

        try {
            $result = DB::transaction(function () use ($token, $paths, $secret): string {
                return $this->persist($token, $paths, $secret);
            });
        } catch (Throwable $error) {
            $this->storage->delete($paths);

            throw $error;
        }

        if ($result !== self::REGISTERED) {
            $this->storage->delete($paths);
        }

        return $result;
    }

    /**
     * Ruta de la miniatura para el enlace usado, solo si mostrar_registro_enviado está encendido (CA-11).
     */
    public function thumbnailPath(string $token): string
    {
        $link = $this->findLink($token);
        $identity = $link->estado === IdentityLink::USED && $this->showsSentRegistration()
            ? $this->identityOf($link)
            : null;

        if ($identity === null) {
            throw IdentityLinkException::notFound();
        }

        return $identity->foto_miniatura_ruta;
    }

    /**
     * @param array{foto_ruta: string, foto_miniatura_ruta: string} $paths
     * @param array{ci_cifrado: string, ci_hmac: string} $secret
     */
    private function persist(string $token, array $paths, array $secret): string
    {
        /** @var IdentityLink|null $link */
        $link = IdentityLink::query()->where('token_hash', IdentityToken::hash($token))->lockForUpdate()->first();

        if ($link === null) {
            throw IdentityLinkException::notFound();
        }

        // Otro envío del mismo enlace ganó la carrera mientras se procesaba la foto.
        if ($link->estado === IdentityLink::USED) {
            return self::ALREADY_DONE;
        }

        if (! $this->isUsable($link)) {
            throw IdentityLinkException::expired();
        }

        $now = now();

        if ($this->identityOf($link) === null) {
            $identity = new StudentIdentity([
                'id_estudiante' => $link->id_estudiante,
                'id_gestion_periodo' => $link->id_gestion_periodo,
                'id_enlace' => $link->id_enlace,
            ]);
            $identity->ci_cifrado = $secret['ci_cifrado'];
            $identity->ci_hmac = $secret['ci_hmac'];
            $identity->foto_ruta = $paths['foto_ruta'];
            $identity->foto_miniatura_ruta = $paths['foto_miniatura_ruta'];
            $identity->fecha_envio = $now;
            $identity->save();
            $result = self::REGISTERED;
        } else {
            // Ya registró en el período con otro enlace: este se cierra sin cambiar nada.
            $result = self::ALREADY_DONE;
        }

        $link->estado = IdentityLink::USED;
        $link->fecha_uso = $now;
        $link->save();

        if ($result === self::REGISTERED) {
            $this->audit->registrar('CREAR', 'identidad_estudiante', null, [
                'id_estudiante' => $link->id_estudiante,
                'id_gestion_periodo' => $link->id_gestion_periodo,
                'id_enlace' => $link->id_enlace,
                'origen' => self::AUDIT_ORIGIN,
                'ci_registrado' => true,
                'foto_registrada' => true,
            ], $link->id_usuario_solicitante);
        }

        return $result;
    }

    private function findLink(string $token): IdentityLink
    {
        if (! IdentityToken::isWellFormed($token)) {
            throw IdentityLinkException::notFound();
        }

        $link = IdentityLink::query()->where('token_hash', IdentityToken::hash($token))->first();

        // Un enlace que todavía no salió no se puede abrir.
        if ($link === null || $link->estado === IdentityLink::PENDING) {
            throw IdentityLinkException::notFound();
        }

        return $link;
    }

    /** Vigente: enviado y dentro de su plazo. Vencido, revocado, con error o en revisión no sirve (CA-3). */
    private function isUsable(IdentityLink $link): bool
    {
        return $link->estado === IdentityLink::SENT
            && $link->vence_en !== null
            && $link->vence_en->isFuture();
    }

    /** @return array<string, mixed> */
    private function usedView(IdentityLink $link): array
    {
        $identity = $this->showsSentRegistration() ? $this->identityOf($link) : null;

        if ($identity === null) {
            return ['estado' => self::LINK_USED];
        }

        return [
            'estado' => self::LINK_USED,
            'estudiante' => $this->studentView($link->id_estudiante),
            'periodo' => $this->periodLabel($link->id_gestion_periodo),
            'registro' => [
                'ci' => $this->cipher->decrypt($identity->ci_cifrado),
                'fecha_envio' => $identity->fecha_envio->toIso8601String(),
            ],
        ];
    }

    private function identityOf(IdentityLink $link): ?StudentIdentity
    {
        return StudentIdentity::query()
            ->where('id_estudiante', $link->id_estudiante)
            ->where('id_gestion_periodo', $link->id_gestion_periodo)
            ->first();
    }

    private function showsSentRegistration(): bool
    {
        return (bool) config('sciem.registro_identidad.mostrar_registro_enviado', false);
    }

    /** @return array{nombre_completo: string, cod_sis: string} */
    private function studentView(int $studentId): array
    {
        $student = Student::query()
            ->select(['id_estudiante', 'cod_sis', 'nombre', 'apellido_paterno', 'apellido_materno'])
            ->findOrFail($studentId);

        return ['nombre_completo' => $student->nombre_completo, 'cod_sis' => $student->cod_sis];
    }

    private function periodLabel(int $periodId): ?string
    {
        return Period::query()->withLabel()->find($periodId)?->label;
    }
}
