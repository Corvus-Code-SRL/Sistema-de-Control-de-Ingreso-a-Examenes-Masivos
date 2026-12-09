<?php

namespace App\Services\Exams;

use App\Exceptions\Exams\TemporaryAssistantOwnershipException;
use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Models\TemporaryAssistant;
use App\Services\Security\TemporaryAssistantLifetime;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Gestiona la consulta de auxiliares temporales de un examen por su docente propietario.
 *
 * Los exámenes finalizados se consultan en modo de solo lectura.
 */
class TemporaryAssistantQueryService
{
    private TemporaryAssistantLifetime $lifetime;

    public function __construct(TemporaryAssistantLifetime $lifetime)
    {
        $this->lifetime = $lifetime;
    }

    /**
     * @return array{
     *     estado: string,
     *     nombre_examen: string,
     *     editable: bool,
     *     ambientes: Collection,
     *     auxiliares: Collection
     * }
     */
    public function listForExam(Exam $exam, string $teacherId, ?Carbon $now = null): array
    {
        if ((string) $exam->id_usuario_docente !== $teacherId) {
            throw new TemporaryAssistantOwnershipException();
        }

        $examDate = $exam->fecha->toDateString();
        $classrooms = $exam->classrooms()->orderBy('nro_aula')->get()->keyBy('id_ambiente');
        $rooms = ExamAssistant::query()
            ->where('id_examen', $exam->id_examen)
            ->where('tipo', ExamAssistant::TYPE_TEMPORARY)
            ->pluck('id_ambiente', 'id_usuario');

        $assistants = TemporaryAssistant::query()
            ->where('id_examen', $exam->id_examen)
            ->with('user')
            ->get()
            ->sortBy(fn (TemporaryAssistant $profile) => $profile->user->nombre_completo)
            ->values()
            ->map(fn (TemporaryAssistant $profile) => [
                'perfil' => $profile,
                'usuario' => $profile->user,
                'ambiente' => $classrooms->get($rooms->get($profile->id_usuario)),
                'estado' => $this->lifetime->stateOf($profile, $examDate, $now),
                'vence_en' => $this->lifetime->expiresAt($examDate),
            ]);

        return [
            'estado' => $exam->estado,
            'nombre_examen' => $exam->nombre_examen,
            'editable' => in_array($exam->estado, [Exam::PROGRAMADO, Exam::EN_CURSO], true),
            'ambientes' => $classrooms->values(),
            'auxiliares' => $assistants,
        ];
    }
}
