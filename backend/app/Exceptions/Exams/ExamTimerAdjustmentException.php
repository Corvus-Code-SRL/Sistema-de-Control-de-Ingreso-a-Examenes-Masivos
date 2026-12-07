<?php

namespace App\Exceptions\Exams;

/**
 * El ajuste del cronómetro no cabe: pasaría del fin oficial del examen o lo dejaría por debajo del tiempo ya
 * transcurrido. Responde 409 con el motivo en español.
 */
class ExamTimerAdjustmentException extends ExamStateException
{
    public static function aboveLimit(): self
    {
        return new self(
            'El tiempo solicitado excede el límite disponible. Para dar más tiempo, amplíe el horario del examen.'
        );
    }

    public static function belowElapsed(): self
    {
        return new self('El cronómetro no puede quedar por debajo del tiempo ya transcurrido.');
    }
}
