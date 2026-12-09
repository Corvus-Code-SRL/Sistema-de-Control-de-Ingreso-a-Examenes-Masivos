<?php

namespace Tests\Feature\EntryControl;

use App\Models\LateEntryRequest;
use App\Models\StudentExam;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsLateEntryExam;
use Tests\TestCase;

/**
 * Con el PostgreSQL del servidor en America/La_Paz, el ingreso con retraso debe guardar la misma hora que ve el
 * usuario. Es el caso reportado: pedido a las 10:12 y autorizado a las 10:20, y el estudiante aparecía 4 horas después.
 */
class LateEntryServerTimezoneTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsLateEntryExam;

    private ?string $previousPgtz = null;

    protected function setUp(): void
    {
        // Antes de arrancar: la conexión que abre la transacción de la prueba ya debe nacer con el PGTZ del servidor.
        $value = getenv('PGTZ');
        $this->previousPgtz = $value === false ? null : $value;
        putenv('PGTZ=America/La_Paz');

        parent::setUp();
        $this->seedLateEntryExam();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        putenv($this->previousPgtz === null ? 'PGTZ' : 'PGTZ=' . $this->previousPgtz);

        parent::tearDown();
    }

    private function instant(string $table, string $column, int $id, string $key): string
    {
        return (string) DB::selectOne(
            "select to_char({$column} at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS') as v from {$table} where {$key} = ?",
            [$id]
        )->v;
    }

    public function test_pedido_y_autorizacion_guardan_la_hora_local_de_la_sede(): void
    {
        $this->travelToLocal('10:12');
        $this->actAsUserId($this->assistantBId);
        $requestId = (int) $this->postJson($this->lateEntryUrl('solicitudes'), [
            'id_estudiante' => $this->secondStudentId,
            'ci' => $this->studentColumn($this->secondStudentId, 'ci'),
            'id_ambiente' => $this->otraAulaId,
        ])->assertCreated()->assertJsonPath('data.hora_solicitud', '10:12')->json('data.id_solicitud');

        $this->travelToLocal('10:20');
        $this->actAsTeacher($this->docenteId);
        $this->postJson($this->lateEntryUrl("solicitudes/{$requestId}/autorizar"))
            ->assertOk()
            ->assertJsonPath('data.estado', LateEntryRequest::AUTORIZADA)
            ->assertJsonPath('data.hora_solicitud', '10:12');

        // 10:12 y 10:20 en La Paz (UTC-4) son 14:12 y 14:20 UTC.
        $this->assertSame(
            '2026-10-31 14:12:00',
            $this->instant('solicitud_ingreso_retraso', 'solicitado_en', $requestId, 'id_solicitud')
        );
        $this->assertSame(
            '2026-10-31 14:20:00',
            $this->instant('solicitud_ingreso_retraso', 'resuelto_en', $requestId, 'id_solicitud')
        );

        $entry = $this->entryOf($this->secondStudentId);
        $this->assertSame(StudentExam::CON_RETRASO, $entry->estado_ingreso);
        $this->assertSame('10:12:00', $entry->hora_ingreso);
        // `hora_ingreso` es la hora del pedido; `registrado_en`, el instante en que el docente lo autorizó.
        $this->assertSame(
            '2026-10-31 14:20:00',
            (string) DB::selectOne(
                "select to_char(registrado_en at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS') as v
                from examen_estudiante where id_examen = ? and id_estudiante = ?",
                [$this->exam->id_examen, $this->secondStudentId]
            )->v
        );
    }
}
