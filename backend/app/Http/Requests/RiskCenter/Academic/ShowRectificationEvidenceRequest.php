<?php

namespace App\Http\Requests\RiskCenter\Academic;

use App\Http\Requests\Concerns\SelectsEvidence;

/** El docente descarga la evidencia del reporte o del rechazo de una solicitud suya (HU-062). */
class ShowRectificationEvidenceRequest extends RespondRectificationRequest
{
    use SelectsEvidence;
}
