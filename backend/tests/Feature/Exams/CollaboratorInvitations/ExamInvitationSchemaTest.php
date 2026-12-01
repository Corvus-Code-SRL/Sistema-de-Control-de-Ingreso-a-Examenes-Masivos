<?php

namespace Tests\Feature\Exams\CollaboratorInvitations;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsCollaboratorInvitations;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

/**
 * HU-026: restricciones de invitacion_examen (estados, fechas de cada estado, no autoinvitación, una sola
 * invitación vigente por docente) y la acción de bitácora INVITAR_COLABORADOR.
 */
class ExamInvitationSchemaTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;
    use AssignsIncidentRole;
    use SeedsCollaboratorInvitations;

    private ?\App\Models\Exam $exam = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedExamCatalog();
        $this->exam = $this->createExam();
    }

    private function row(string $state, string $invited, array $overrides = []): array
    {
        return array_merge([
            'id_examen' => $this->exam->id_examen,
            'id_docente_creador' => $this->docenteId,
            'id_docente_invitado' => $invited,
            'fecha_invitacion' => '2026-11-01 10:00:00+00',
            'estado' => $state,
        ], $overrides);
    }

    private function assertRejected(callable $statement, string $constraint): void
    {
        try {
            DB::transaction($statement);
            $this->fail("La base debía rechazar la fila ({$constraint}).");
        } catch (QueryException $exception) {
            $this->assertStringContainsString($constraint, $exception->getMessage());
        }
    }

    public function test_el_enum_admite_sin_efecto_y_las_columnas_tienen_su_valor_por_defecto(): void
    {
        $labels = collect(DB::select(
            "select enumlabel from pg_enum e join pg_type t on t.oid = e.enumtypid
             where t.typname = 'estado_invitacion' order by e.enumsortorder"
        ))->pluck('enumlabel')->all();

        $this->assertSame(['PENDIENTE', 'ACEPTADA', 'RECHAZADA', 'SIN_EFECTO'], $labels);
        $this->assertTrue(Schema::hasColumns('invitacion_examen', ['permite_agregar_grupos', 'fecha_sin_efecto']));

        DB::table('invitacion_examen')->insert($this->row('PENDIENTE', $this->otroDocenteId));
        $stored = DB::table('invitacion_examen')->first();

        $this->assertTrue($stored->permite_agregar_grupos);
        $this->assertNull($stored->fecha_sin_efecto);
    }

    public function test_el_check_de_estado_exige_las_fechas_de_cada_estado(): void
    {
        $guest = $this->otroDocenteId;
        $check = 'chk_invitacion_examen_estado';

        $this->assertRejected(fn () => DB::table('invitacion_examen')->insert(
            $this->row('PENDIENTE', $guest, ['fecha_respuesta' => '2026-11-02 10:00:00+00'])
        ), $check);
        $this->assertRejected(fn () => DB::table('invitacion_examen')->insert(
            $this->row('PENDIENTE', $guest, ['fecha_sin_efecto' => '2026-11-02 10:00:00+00'])
        ), $check);
        $this->assertRejected(fn () => DB::table('invitacion_examen')->insert(
            $this->row('ACEPTADA', $guest)
        ), $check);
        $this->assertRejected(fn () => DB::table('invitacion_examen')->insert(
            $this->row('SIN_EFECTO', $guest)
        ), $check);
        $this->assertRejected(fn () => DB::table('invitacion_examen')->insert(
            $this->row('SIN_EFECTO', $guest, [
                'fecha_sin_efecto' => '2026-11-02 10:00:00+00',
                'fecha_respuesta' => '2026-11-02 10:00:00+00',
            ])
        ), $check);

        DB::table('invitacion_examen')->insert($this->row('SIN_EFECTO', $guest, [
            'fecha_sin_efecto' => '2026-11-02 10:00:00+00',
        ]));
        $this->assertSame(1, DB::table('invitacion_examen')->count());
    }

    public function test_un_docente_no_se_invita_a_si_mismo(): void
    {
        $this->assertRejected(
            fn () => DB::table('invitacion_examen')->insert($this->row('PENDIENTE', $this->docenteId)),
            'chk_invitacion_examen_no_autoinvitacion'
        );
    }

    public function test_el_indice_parcial_solo_cubre_pendientes_y_aceptadas(): void
    {
        $guest = $this->otroDocenteId;

        DB::table('invitacion_examen')->insert($this->row('RECHAZADA', $guest, [
            'fecha_respuesta' => '2026-11-02 10:00:00+00',
        ]));
        DB::table('invitacion_examen')->insert($this->row('SIN_EFECTO', $guest, [
            'fecha_sin_efecto' => '2026-11-02 10:00:00+00',
        ]));
        DB::table('invitacion_examen')->insert($this->row('PENDIENTE', $guest));

        $this->assertRejected(
            fn () => DB::table('invitacion_examen')->insert($this->row('PENDIENTE', $guest)),
            'uq_invitacion_examen_vigente'
        );
        $this->assertSame(3, DB::table('invitacion_examen')->count());
    }

    public function test_registra_la_accion_de_bitacora_una_sola_vez(): void
    {
        $this->assertSame(1, DB::table('accion')->where('operacion', 'INVITAR_COLABORADOR')->count());
        $this->assertSame(
            'INSERT',
            DB::table('accion')->where('operacion', 'INVITAR_COLABORADOR')->value('tipo_operacion')
        );
    }
}
