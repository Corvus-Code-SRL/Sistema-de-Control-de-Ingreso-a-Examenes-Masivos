<?php

namespace Tests\Concerns;

use App\Models\IdentityLink;
use App\Support\Identity\IdentityToken;
use App\Support\RecordStatus;
use Illuminate\Support\Facades\DB;

/**
 * Enlaces de registro de identidad (HU-070, HU-069) para las pruebas. Se apoya en SeedsAcademicCatalog:
 * el grupo y el docente salen de ahí.
 */
trait SeedsIdentityLinks
{
    protected function createStudentInGroup(int $groupId, string $codSis, array $overrides = []): int
    {
        $studentId = (int) DB::table('estudiante')->insertGetId(array_merge([
            'cod_sis' => $codSis,
            'nombre' => 'Camila',
            'apellido_paterno' => 'Álvarez',
            'apellido_materno' => 'Rojas',
            'estado' => RecordStatus::ACTIVE,
        ], $overrides), 'id_estudiante');

        DB::table('grupo_estudiante')->insert([
            'id_grupo' => $groupId,
            'id_estudiante' => $studentId,
            'fecha_inscripcion' => '2026-02-15',
            'estado' => RecordStatus::ACTIVE,
        ]);

        return $studentId;
    }

    /**
     * Crea un enlace en el estado pedido. Para ENVIADO y USADO genera el token y lo devuelve.
     *
     * @return array{id: int, token: string|null}
     */
    protected function createIdentityLink(
        int $studentId,
        int $groupId,
        string $teacherId,
        string $state = IdentityLink::SENT,
        ?string $expiresAt = null
    ): array {
        $token = null;
        $row = [
            'id_estudiante' => $studentId,
            'id_grupo' => $groupId,
            'id_gestion_periodo' => (int) DB::table('grupo')->where('id_grupo', $groupId)->value('id_gestion_periodo'),
            'id_usuario_solicitante' => $teacherId,
            'estado' => $state,
        ];

        if ($state !== IdentityLink::PENDING) {
            $generated = IdentityToken::generate();
            $token = $generated['token'];
            $row['token_hash'] = $generated['hash'];
            $row['fecha_envio'] = now()->subDay();
            $row['vence_en'] = $expiresAt ?? now()->addDays(6)->toDateTimeString();
        }

        if ($state === IdentityLink::USED) {
            $row['fecha_uso'] = now()->subHour();
        }

        $id = (int) DB::table('enlace_registro_identidad')->insertGetId($row, 'id_enlace');

        return ['id' => $id, 'token' => $token];
    }
}
