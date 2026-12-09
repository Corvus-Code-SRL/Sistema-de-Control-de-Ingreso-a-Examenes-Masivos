<?php

namespace App\Services\EntryControl;

use App\Models\Exam;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Confirma el ingreso ordinario en una transacción con bloqueo del examen y del estudiante.
 */
class EntryConfirmationService
{
    private VerificationService $verification;
    private EntryControlSnapshotService $snapshots;
    private EntryRoomPolicy $rooms;

    public function __construct(
        VerificationService $verification,
        EntryControlSnapshotService $snapshots,
        EntryRoomPolicy $rooms
    ) {
        $this->verification = $verification;
        $this->snapshots = $snapshots;
        $this->rooms = $rooms;
    }

    public function confirm(Exam $exam, array $input, User $actor): array
    {
        try {
            $result = DB::transaction(function () use ($exam, $input, $actor): array {
                // Primero bloquear el examen, igual que el inicio automático.
                // El re-chequeo impide guardar un ingreso con un estado obsoleto.
                $currentExam = Exam::query()
                    ->whereKey($exam->id_examen)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array($currentExam->estado, [Exam::PROGRAMADO, Exam::EN_CURSO], true)
                    || CloseOrdinaryEntryService::isClosed((int) $currentExam->id_examen)
                    || ! $this->snapshots->ready((int) $currentExam->id_examen)) {
                    $started = $currentExam->estado === Exam::FINALIZADO;

                    return [
                        'creado' => false,
                        'veredicto' => $started ? 'EXAMEN_INICIADO' : 'INGRESO_CERRADO',
                        'motivo' => match (true) {
                            $currentExam->estado === Exam::FINALIZADO => 'El examen ya finalizó.',
                            $started => 'El examen ya inició.',
                            default => 'El control de ingreso no está disponible.',
                        },
                    ];
                }

                $student = Student::query()
                    ->whereKey((int) $input['id_estudiante'])
                    ->lockForUpdate()
                    ->first();

                if ($student === null) {
                    return [
                        'creado' => false,
                        'veredicto' => 'NO_ENCONTRADO',
                        'motivo' => 'No se encontró al estudiante.',
                    ];
                }

                $verdict = $this->verification->verify(
                    (int) $exam->id_examen,
                    $input,
                    $actor
                );

                if (! $verdict['autorizado']) {
                    return [
                        'creado' => false,
                        'veredicto' => $verdict['veredicto'],
                        'motivo' => $verdict['motivo'],
                        'ingreso_previo' => $verdict['ingreso_previo'],
                    ];
                }

                // PostgreSQL conserva la última palabra ante un snapshot atrasado o
                // dos confirmaciones concurrentes.
                $existing = DB::table('examen_estudiante')
                    ->where('id_examen', $exam->id_examen)
                    ->where('id_estudiante', $student->id_estudiante)
                    ->first(['estado_ingreso']);

                if ($existing !== null && in_array(
                    $existing->estado_ingreso,
                    ['INGRESO', 'CON_RETRASO'],
                    true
                )) {
                    return [
                        'creado' => false,
                        'veredicto' => 'DUPLICADO',
                        'motivo' => 'El estudiante ya registró su ingreso.',
                        'ingreso_previo' => null,
                    ];
                }

                $roomId = (int) $input['id_ambiente'];
                $resolution = $this->rooms->resolve(
                    (int) $exam->id_examen,
                    $verdict,
                    $roomId,
                    (bool) ($input['confirmar_aviso_ambiente'] ?? false)
                );
                $instant = Carbon::now('UTC');
                $local = $instant->copy()->setTimezone(config('sciem.zona_horaria'));
                $attributes = [
                    'estado_habilitacion' => 'HABILITADO',
                    'estado_ingreso' => 'INGRESO',
                    'hora_ingreso' => $local->format('H:i:s'),
                    'id_ambiente' => $roomId,
                    'id_ambiente_planificado' => $resolution['id_ambiente_planificado'],
                    'id_usuario_controlador' => $actor->id_usuario,
                    'registrado_en' => $instant->format('Y-m-d H:i:sP'),
                ];

                if ($existing === null) {
                    DB::table('examen_estudiante')->insert($attributes + [
                        'id_examen' => $exam->id_examen,
                        'id_estudiante' => $student->id_estudiante,
                        'id_grupo' => $verdict['grupo']['id_grupo'],
                    ]);
                } else {
                    DB::table('examen_estudiante')
                        ->where('id_examen', $exam->id_examen)
                        ->where('id_estudiante', $student->id_estudiante)
                        ->where('estado_ingreso', 'NO_INGRESO')
                        ->update($attributes);
                }

                $this->rooms->audit(
                    (int) $exam->id_examen,
                    (int) $student->id_estudiante,
                    $roomId,
                    $resolution,
                    (string) $actor->id_usuario
                );

                return [
                    'creado' => true,
                    'veredicto' => 'INGRESO_REGISTRADO',
                    'id_estudiante' => (int) $student->id_estudiante,
                    'id_ambiente' => $roomId,
                    'id_ambiente_planificado' => $resolution['id_ambiente_planificado'],
                    'fuera_de_ambiente' => $resolution['id_ambiente_planificado'] !== null,
                    'id_usuario_controlador' => $actor->id_usuario,
                    'registrado_en' => $instant->toIso8601String(),
                    'hora_ingreso' => $local->format('H:i:s'),
                ];
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            return ['creado' => false, 'veredicto' => 'DUPLICADO', 'motivo' => 'El estudiante ya registró su ingreso.'];
        }

        if ($result['creado']) {
            try {
                $this->snapshots->markEntered(
                    (int) $exam->id_examen,
                    $result['id_estudiante'],
                    $result['id_ambiente'],
                    $actor,
                    $result['registrado_en'],
                    $result['hora_ingreso']
                );
            } catch (\Throwable $exception) {
                // El ingreso ya quedó confirmado en PostgreSQL. El job reconstruirá
                // el snapshot si Redis perdió el estado operativo.
                Log::error('Ingreso persistido, pero no se pudo actualizar Redis', [
                    'id_examen' => $exam->id_examen,
                    'id_estudiante' => $result['id_estudiante'],
                    'motivo' => $exception->getMessage(),
                ]);
                try {
                    $this->snapshots->deactivate((int) $exam->id_examen);
                } catch (\Throwable $deactivationError) {
                    Log::error('Tampoco se pudo invalidar el snapshot Redis', [
                        'id_examen' => $exam->id_examen,
                        'motivo' => $deactivationError->getMessage(),
                    ]);
                }
            }
        }

        return $result;
    }
}
