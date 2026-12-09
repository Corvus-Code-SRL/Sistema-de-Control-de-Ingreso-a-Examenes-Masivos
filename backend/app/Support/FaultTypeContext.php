<?php

namespace App\Support;

/**
 * Momento en que puede reportarse un tipo de falta (tipo_falta.contexto). El control de ingreso, incluido el ingreso
 * con retraso, usa ENTRY; el reporte durante el examen usa IN_PROGRESS.
 */
final class FaultTypeContext
{
    public const ENTRY = 'INGRESO';

    public const IN_PROGRESS = 'EN_CURSO';

    /** El tipo sirve en los dos momentos. */
    public const BOTH = 'AMBOS';

    /** Contextos que un reporte puede tener y por los que se puede filtrar el catálogo. */
    public const REPORTABLE = [self::ENTRY, self::IN_PROGRESS];
}
