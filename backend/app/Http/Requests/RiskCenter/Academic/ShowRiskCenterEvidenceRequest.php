<?php

namespace App\Http\Requests\RiskCenter\Academic;

use App\Http\Requests\Concerns\SelectsEvidence;

/** Descarga de la evidencia de un registro de la Central de Riesgo. */
class ShowRiskCenterEvidenceRequest extends RiskCenterRequest
{
    use SelectsEvidence;
}
