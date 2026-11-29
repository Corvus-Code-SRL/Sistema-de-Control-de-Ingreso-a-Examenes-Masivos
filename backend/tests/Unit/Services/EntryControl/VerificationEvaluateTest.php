<?php

namespace Tests\Unit\Services\EntryControl;

use App\Services\EntryControl\EntryControlSnapshotService;
use App\Services\EntryControl\EntryRoomPolicy;
use App\Services\EntryControl\IdentificationService;
use App\Services\EntryControl\StudentCiMatcher;
use App\Services\EntryControl\VerificationService;
use App\Services\RiskCenter\Academic\RiskCenterQueryService;
use PHPUnit\Framework\TestCase;

/**
 * Reglas de VerificationService::evaluate(): sin base de datos, sin Redis y sin sesión.
 * Las dependencias son dobles que fallan si se las llama.
 */
class VerificationEvaluateTest extends TestCase
{
    private const ROOM_A = 10;
    private const ROOM_B = 20;

    private VerificationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $snapshots = $this->createMock(EntryControlSnapshotService::class);
        $snapshots->expects($this->never())->method($this->anything());
        $identification = $this->createMock(IdentificationService::class);
        $identification->expects($this->never())->method($this->anything());
        $riskCenter = $this->createMock(RiskCenterQueryService::class);
        $riskCenter->expects($this->never())->method($this->anything());

        $this->service = new VerificationService(
            $snapshots,
            $identification,
            $riskCenter,
            $this->createMock(EntryRoomPolicy::class),
            $this->createMock(StudentCiMatcher::class)
        );
    }

    /** @param array<string, mixed> $overrides */
    private function record(array $overrides = []): array
    {
        return array_replace([
            'estudiante' => [
                'id_estudiante' => 7,
                'cod_sis' => '202400001',
                'ci_estado' => 'COINCIDE',
                'ci_pendiente' => false,
                'nombre_completo' => 'Ana Pérez Rojas',
                'carrera' => 'Sistemas',
                'foto_url' => null,
            ],
            'grupo' => ['id_grupo' => 3, 'num_grupo' => '1'],
            'estado_habilitacion' => null,
            'ambiente_asignado' => ['id_ambiente' => self::ROOM_A, 'nro_aula' => '691A'],
            'antecedentes' => ['total' => 0, 'latest' => null],
            'ingreso_previo' => null,
        ], $overrides);
    }

    public function test_autoriza_al_estudiante_del_ambiente_de_control(): void
    {
        $result = $this->service->evaluate($this->record(), ['ci' => '1234567']);

        $this->assertTrue($result['autorizado']);
        $this->assertSame(VerificationService::AUTHORIZED, $result['veredicto']);
        $this->assertSame(VerificationService::AUTHORIZED_MESSAGE, $result['motivo']);
        $this->assertNull($result['auxiliar']);
    }

    public function test_el_ambiente_ya_no_rechaza_la_verificacion(): void
    {
        $result = $this->service->evaluate($this->record(), []);

        $this->assertTrue($result['autorizado']);
        $this->assertSame(VerificationService::AUTHORIZED, $result['veredicto']);
    }

    public function test_sin_grupo_no_pertenece_al_examen(): void
    {
        $result = $this->service->evaluate($this->record(['grupo' => null]), []);

        $this->assertSame(VerificationService::NOT_IN_EXAM, $result['veredicto']);
        $this->assertSame('No pertenece a los grupos de este examen', $result['motivo']);
    }

    public function test_no_habilitado(): void
    {
        $result = $this->service->evaluate(
            $this->record(['estado_habilitacion' => 'NO_HABILITADO']),
            []);

        $this->assertSame(VerificationService::NOT_ENABLED, $result['veredicto']);
    }

    private function withCiState(string $state): array
    {
        return $this->record(['estudiante' => array_replace($this->record()['estudiante'], ['ci_estado' => $state])]);
    }

    public function test_ci_distinto_no_coincide(): void
    {
        $result = $this->service->evaluate($this->withCiState('NO_COINCIDE'), ['ci' => '7654321']);

        $this->assertSame(VerificationService::CI_MISMATCH, $result['veredicto']);
        $this->assertSame('El CI no coincide con el registrado', $result['motivo']);
    }

    public function test_sin_ci_presentado_o_registrado_no_compara(): void
    {
        $withoutPresented = $this->service->evaluate($this->withCiState('NO_PRESENTADO'), ['ci' => null]);
        $withoutRegistered = $this->service->evaluate($this->withCiState('NO_REGISTRADO'), ['ci' => '7654321']);

        $this->assertTrue($withoutPresented['autorizado']);
        $this->assertTrue($withoutRegistered['autorizado']);
    }

    public function test_ingreso_previo_indica_hora_y_ambiente(): void
    {
        $result = $this->service->evaluate(
            $this->record(['ingreso_previo' => ['hora_ingreso' => '10:01:33', 'nro_aula' => '691A']]),
            []);

        $this->assertSame(VerificationService::DUPLICATE, $result['veredicto']);
        $this->assertSame('Ya ingresó a las 10:01 por el 691A', $result['motivo']);
    }

    public function test_sin_ambiente_asignado_tambien_autoriza(): void
    {
        $result = $this->service->evaluate($this->record(['ambiente_asignado' => null]), []);

        $this->assertTrue($result['autorizado']);
    }

    public function test_respeta_el_orden_de_las_reglas(): void
    {
        $everythingWrong = $this->record([
            'estado_habilitacion' => 'NO_HABILITADO',
            'ingreso_previo' => ['hora_ingreso' => '10:01:00', 'nro_aula' => '691A'],
            'ambiente_asignado' => null,
        ]);

        $this->assertSame(
            VerificationService::NOT_ENABLED,
            $this->service->evaluate($everythingWrong, ['ci' => '7654321'])['veredicto']
        );

        $everythingWrong['estado_habilitacion'] = null;
        $everythingWrong['estudiante']['ci_estado'] = 'NO_COINCIDE';
        $this->assertSame(
            VerificationService::CI_MISMATCH,
            $this->service->evaluate($everythingWrong, ['ci' => '7654321'])['veredicto']
        );
        $everythingWrong['estudiante']['ci_estado'] = 'COINCIDE';
        $this->assertSame(
            VerificationService::DUPLICATE,
            $this->service->evaluate($everythingWrong, [])['veredicto']
        );
    }

    public function test_conserva_el_formato_antiguo_de_antecedentes(): void
    {
        $result = $this->service->evaluate(
            $this->record(['antecedentes' => [
                'cantidad' => 2,
                'detalles' => [['tipo' => 'Suplantación', 'fecha' => '2026-05-01']],
            ]]),
            []);

        $this->assertSame(
            ['total' => 2, 'latest' => ['tipo_falta' => 'Suplantación', 'fecha_registro' => '2026-05-01']],
            $result['antecedentes']
        );
    }

    public function test_estudiante_sin_fila_es_habilitado(): void
    {
        $record = [
            'estudiante' => [
                'id_estudiante' => 1,
                'cod_sis' => '202210443',
                'ci_estado' => 'COINCIDE',
                'ci_pendiente' => false,
                'nombre_completo' => 'Álvarez Rojas, Camila',
                'carrera' => 'Sistemas',
                'foto_url' => null,
            ],
            'grupo' => ['id_grupo' => 2, 'num_grupo' => '2'],
            'estado_habilitacion' => 'HABILITADO',
            'observacion' => null,
            'ambiente_asignado' => ['id_ambiente' => 1, 'nro_aula' => 'A-101'],
            'antecedentes' => ['total' => 0, 'latest' => null],
            'ingreso_previo' => null,
        ];

        $result = (new VerificationService(
            $this->createMock(EntryControlSnapshotService::class),
            $this->createMock(IdentificationService::class),
            $this->createMock(RiskCenterQueryService::class),
            $this->createMock(EntryRoomPolicy::class),
            $this->createMock(StudentCiMatcher::class)
        ))->evaluate($record, []);

        $this->assertSame(VerificationService::AUTHORIZED, $result['veredicto']);
        $this->assertTrue($result['autorizado']);
    }

    public function test_estudiante_no_habilitado_es_rechazado_con_motivo(): void
    {
        $record = [
            'estudiante' => [
                'id_estudiante' => 1,
                'cod_sis' => '202210443',
                'ci_estado' => 'COINCIDE',
                'ci_pendiente' => false,
                'nombre_completo' => 'Álvarez Rojas, Camila',
                'carrera' => 'Sistemas',
                'foto_url' => null,
            ],
            'grupo' => ['id_grupo' => 2, 'num_grupo' => '2'],
            'estado_habilitacion' => 'NO_HABILITADO',
            'observacion' => 'ASISTENCIA_INSUFICIENTE',
            'ambiente_asignado' => ['id_ambiente' => 1, 'nro_aula' => 'A-101'],
            'antecedentes' => ['total' => 0, 'latest' => null],
            'ingreso_previo' => null,
        ];

        $result = (new VerificationService(
            $this->createMock(EntryControlSnapshotService::class),
            $this->createMock(IdentificationService::class),
            $this->createMock(RiskCenterQueryService::class),
            $this->createMock(EntryRoomPolicy::class),
            $this->createMock(StudentCiMatcher::class)
        ))->evaluate($record, []);

        $this->assertSame(VerificationService::NOT_ENABLED, $result['veredicto']);
        $this->assertFalse($result['autorizado']);
        $this->assertStringContainsString('Motivo: Asistencia insuficiente', $result['motivo']);
    }

    public function test_estudiante_no_habilitado_con_motivo_otro_muestra_detalle(): void
    {
        $record = [
            'estudiante' => [
                'id_estudiante' => 1,
                'cod_sis' => '202210443',
                'ci_estado' => 'COINCIDE',
                'ci_pendiente' => false,
                'nombre_completo' => 'Álvarez Rojas, Camila',
                'carrera' => 'Sistemas',
                'foto_url' => null,
            ],
            'grupo' => ['id_grupo' => 2, 'num_grupo' => '2'],
            'estado_habilitacion' => 'NO_HABILITADO',
            'observacion' => 'OTRO: Documento pendiente',
            'ambiente_asignado' => ['id_ambiente' => 1, 'nro_aula' => 'A-101'],
            'antecedentes' => ['total' => 0, 'latest' => null],
            'ingreso_previo' => null,
        ];

        $result = (new VerificationService(
            $this->createMock(EntryControlSnapshotService::class),
            $this->createMock(IdentificationService::class),
            $this->createMock(RiskCenterQueryService::class),
            $this->createMock(EntryRoomPolicy::class),
            $this->createMock(StudentCiMatcher::class)
        ))->evaluate($record, []);

        $this->assertSame(VerificationService::NOT_ENABLED, $result['veredicto']);
        $this->assertStringContainsString('Motivo: Documento pendiente', $result['motivo']);
    }

    public function test_estudiante_que_no_figura_en_la_lista_cargada_muestra_su_motivo(): void
    {
        $record = [
            'estudiante' => [
                'id_estudiante' => 1,
                'cod_sis' => '202210443',
                'ci_estado' => 'COINCIDE',
                'ci_pendiente' => false,
                'nombre_completo' => 'Álvarez Rojas, Camila',
                'carrera' => 'Sistemas',
                'foto_url' => null,
            ],
            'grupo' => ['id_grupo' => 2, 'num_grupo' => '2'],
            'estado_habilitacion' => 'NO_HABILITADO',
            'observacion' => 'NO_FIGURA_EN_LISTA',
            'ambiente_asignado' => ['id_ambiente' => 1, 'nro_aula' => 'A-101'],
            'antecedentes' => ['total' => 0, 'latest' => null],
            'ingreso_previo' => null,
        ];

        $result = (new VerificationService(
            $this->createMock(EntryControlSnapshotService::class),
            $this->createMock(IdentificationService::class),
            $this->createMock(RiskCenterQueryService::class),
            $this->createMock(EntryRoomPolicy::class),
            $this->createMock(StudentCiMatcher::class)
        ))->evaluate($record, []);

        $this->assertSame(VerificationService::NOT_ENABLED, $result['veredicto']);
        $this->assertStringContainsString('Motivo: No figura en la lista cargada.', $result['motivo']);
    }
}
