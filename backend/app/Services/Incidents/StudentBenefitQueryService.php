<?php

namespace App\Services\Incidents;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Lista los estudiantes con beneficio de un examen, para el historial y el reporte final. */
class StudentBenefitQueryService
{
    /**
     * @return array<int, array{hora: string, cod_sis: string, estudiante: string, registrado_por: ?string}>
     */
    public function forExam(int $examId): array
    {
        $timezone = config('sciem.zona_horaria');

        return DB::table('estudiante_beneficio as b')
            ->join('estudiante as s', 's.id_estudiante', '=', 'b.id_estudiante')
            ->leftJoin('usuario as u', 'u.id_usuario', '=', 'b.id_usuario_otorgante')
            ->where('b.id_examen', $examId)
            ->orderBy('b.registrado_en')->orderBy('b.id_beneficio')
            ->get([
                'b.registrado_en', 's.cod_sis', 's.nombre', 's.apellido_paterno', 's.apellido_materno',
                'u.nombre as otorgante_nombre', 'u.apellido_paterno as otorgante_paterno',
                'u.apellido_materno as otorgante_materno',
            ])
            ->map(fn ($row) => [
                'hora' => Carbon::parse($row->registrado_en)->setTimezone($timezone)->format('H:i'),
                'cod_sis' => (string) $row->cod_sis,
                'estudiante' => $this->fullName($row->nombre, $row->apellido_paterno, $row->apellido_materno),
                'registrado_por' => $row->otorgante_nombre === null ? null : $this->fullName(
                    $row->otorgante_nombre,
                    $row->otorgante_paterno,
                    $row->otorgante_materno
                ),
            ])->all();
    }

    private function fullName(?string ...$parts): string
    {
        return trim(implode(' ', array_filter($parts)));
    }
}
