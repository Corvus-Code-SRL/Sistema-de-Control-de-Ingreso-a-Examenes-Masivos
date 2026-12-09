<?php

namespace Tests\Concerns;

use App\Models\Exam;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Escenario local de un examen en curso con un estudiante presente y dos aulas. */
trait SeedsInProgressExam
{
    use SeedsExamCatalog;

    protected Exam $progressExam;
    protected Student $progressStudent;

    protected function seedInProgressExam(): void
    {
        $this->seedExamCatalog();
        $this->progressExam = $this->createExam(
            array_merge(['estado' => Exam::EN_CURSO], $this->entryOpen()),
            [$this->aulaId, $this->otraAulaId]
        );

        DB::table('grupo_examen')->insert([
            'id_examen' => $this->progressExam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);

        $this->progressStudent = Student::query()
            ->join('grupo_estudiante as gs', 'gs.id_estudiante', '=', 'estudiante.id_estudiante')
            ->where('gs.id_grupo', $this->grupoPropioId)
            ->orderBy('estudiante.id_estudiante')
            ->select('estudiante.*')
            ->firstOrFail();

        DB::table('examen_estudiante')->insert([
            'id_examen' => $this->progressExam->id_examen,
            'id_estudiante' => $this->progressStudent->id_estudiante,
            'id_grupo' => $this->grupoPropioId,
            'estado_habilitacion' => 'HABILITADO',
            'estado_ingreso' => 'INGRESO',
            'hora_ingreso' => '08:00:00',
            'id_ambiente' => $this->aulaId,
            'id_usuario_controlador' => $this->docenteId,
            'registrado_en' => '2026-10-27 12:00:00+00:00',
        ]);
    }

    protected function incidentUrl(?int $studentId = null): string
    {
        return $this->studentUrl('incidencias', $studentId);
    }

    protected function benefitUrl(?int $studentId = null): string
    {
        return $this->studentUrl('beneficios', $studentId);
    }

    private function studentUrl(string $resource, ?int $studentId): string
    {
        $studentId = $studentId ?? (int) $this->progressStudent->id_estudiante;

        return "/api/examenes/{$this->progressExam->id_examen}/estudiantes/{$studentId}/{$resource}";
    }

    protected function actAsInProgressAssistant(?int $roomId): void
    {
        DB::table('usuario_rol')->where('id_usuario', $this->otroDocenteId)->update([
            'id_rol' => Role::query()->where('nombre_rol', Role::AUXILIAR)->value('id_rol'),
        ]);

        DB::table('examen_auxiliar')->insert([
            'id_examen' => $this->progressExam->id_examen,
            'id_usuario' => $this->otroDocenteId,
            'id_usuario_docente_habilita' => $this->docenteId,
            'id_ambiente' => $roomId,
        ]);

        $this->actingAs(User::query()->findOrFail($this->otroDocenteId));
    }
}
