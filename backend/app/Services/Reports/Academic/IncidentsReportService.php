<?php

namespace App\Services\Reports\Academic;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * HU-063: reporte de incidencias de una facultad, por tipo de incidencia.
 *
 * Reúne dos fuentes:
 * - Los reportes de falta de estudiantes (reporte_estudiante), con su tipo del catálogo tipo_falta y su estado de
 *   revisión (HU-045): pendiente, aprobado o rechazado. Solo un reporte aprobado llega a la Central de Riesgo.
 * - Los intentos de ingreso a un examen ajeno (intento_ingreso con motivo NO_PERTENECE) que nadie reportó:
 *   quedan como «No reportado». Un intento que sí se reportó ya figura con el tipo y el estado de su reporte,
 *   así que no se cuenta dos veces.
 *
 * La facultad y la carrera son las del examen. El rango se interpreta en hora de La Paz.
 */
class IncidentsReportService
{
    public const ALIEN_TYPE = 'AJENO';
    public const ALIEN_LABEL = 'Intento de ingreso a examen ajeno';
    public const NOT_REPORTED = 'NO_REPORTADO';

    public const STATE_LABELS = [
        'APROBADO' => 'Aprobada',
        'PENDIENTE' => 'Pendiente',
        'RECHAZADO' => 'Rechazada',
        self::NOT_REPORTED => 'No reportado',
    ];

    private const PER_PAGE = 10;
    private const ALIEN_REASON = 'NO_PERTENECE';

    public function paginate(array $filters): array
    {
        $perPage = (int) ($filters['per_page'] ?? self::PER_PAGE);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $totals = $this->totals($filters);

        $rows = $this->ordered($filters)
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(fn ($row) => $this->present($row))
            ->all();

        return [
            'data' => $rows,
            'meta' => array_merge([
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($totals['total'] / $perPage)),
                'per_page' => $perPage,
                'from' => $rows === [] ? null : (($page - 1) * $perPage) + 1,
                'to' => $rows === [] ? null : (($page - 1) * $perPage) + count($rows),
            ], $totals),
        ];
    }

    /**
     * Todo el reporte, agrupado por tipo, para el PDF y el Excel. Cada tipo que el filtro admite aparece aunque no
     * tenga filas («Sin registros»).
     */
    public function export(array $filters): array
    {
        $groups = [];

        foreach ($this->applicableTypes($filters) as $type) {
            $groups[$type['clave']] = ['clave' => $type['clave'], 'tipo' => $type['nombre'], 'filas' => []];
        }

        foreach ($this->ordered($filters)->cursor() as $row) {
            $key = $row->id_tipo === null ? self::ALIEN_TYPE : (string) $row->id_tipo;

            if (isset($groups[$key])) {
                $groups[$key]['filas'][] = $this->present($row);
            }
        }

        return [
            'cabecera' => $this->header($filters),
            'grupos' => array_values($groups),
            'total' => array_sum(array_map(fn (array $group) => count($group['filas']), $groups)),
        ];
    }

    private function header(array $filters): array
    {
        $facultyId = $filters['facultad'] ?? null;
        $careerId = $filters['carrera'] ?? null;
        $type = $filters['tipo'] ?? null;
        $state = $filters['estado'] ?? null;

        return [
            'desde' => $filters['desde'],
            'hasta' => $filters['hasta'],
            'facultad' => $facultyId === null
                ? 'Todas'
                : (DB::table('facultad')->where('id_facultad', $facultyId)->value('nombre') ?? 'Todas'),
            'carrera' => $careerId === null
                ? 'Todas'
                : (DB::table('carrera')->where('id_carrera', $careerId)->value('nombre') ?? 'Todas'),
            'una_carrera' => $careerId !== null,
            'tipo' => $type === null ? 'Todos' : $this->typeLabel((string) $type),
            'estado' => $state === null ? 'Todos' : self::STATE_LABELS[$state],
        ];
    }

    /** @return array<int, array{clave: string, nombre: string}> */
    private function applicableTypes(array $filters): array
    {
        $type = isset($filters['tipo']) ? (string) $filters['tipo'] : null;
        $state = $filters['estado'] ?? null;
        $types = [];

        if ($type !== self::ALIEN_TYPE && $state !== self::NOT_REPORTED) {
            $catalog = DB::table('tipo_falta')
                ->when($type !== null, fn ($query) => $query->where('id_falta', (int) $type))
                ->orderBy('nombre')
                ->get(['id_falta', 'nombre']);

            foreach ($catalog as $row) {
                $types[] = ['clave' => (string) $row->id_falta, 'nombre' => $row->nombre];
            }
        }

        if ($this->includesAttempts($filters)) {
            $types[] = ['clave' => self::ALIEN_TYPE, 'nombre' => self::ALIEN_LABEL];
        }

        return $types;
    }

    private function typeLabel(string $type): string
    {
        if ($type === self::ALIEN_TYPE) {
            return self::ALIEN_LABEL;
        }

        return DB::table('tipo_falta')->where('id_falta', (int) $type)->value('nombre') ?? 'Todos';
    }

    /** Totales de la pantalla: incidencias, estudiantes distintos y cuántas hay en cada estado. */
    private function totals(array $filters): array
    {
        $counts = DB::query()
            ->fromSub($this->union($filters), 'i')
            ->selectRaw('COUNT(*) AS total, COUNT(DISTINCT cod_sis) AS estudiantes')
            ->selectRaw("COUNT(*) FILTER (WHERE estado = 'APROBADO') AS aprobadas")
            ->selectRaw("COUNT(*) FILTER (WHERE estado = 'PENDIENTE') AS pendientes")
            ->selectRaw("COUNT(*) FILTER (WHERE estado = 'RECHAZADO') AS rechazadas")
            ->selectRaw("COUNT(*) FILTER (WHERE estado = 'NO_REPORTADO') AS no_reportadas")
            ->first();

        return [
            'total' => (int) $counts->total,
            'total_estudiantes' => (int) $counts->estudiantes,
            'total_aprobadas' => (int) $counts->aprobadas,
            'total_pendientes' => (int) $counts->pendientes,
            'total_rechazadas' => (int) $counts->rechazadas,
            'total_no_reportadas' => (int) $counts->no_reportadas,
        ];
    }

    /** Orden del reporte: tipos del catálogo por nombre, los intentos no reportados al final y, dentro, por fecha. */
    private function ordered(array $filters): Builder
    {
        return DB::query()
            ->fromSub($this->union($filters), 'i')
            ->orderByRaw('(id_tipo IS NULL)')
            ->orderBy('tipo')
            ->orderBy('fecha')
            ->orderBy('origen')
            ->orderBy('id');
    }

    private function union(array $filters): Builder
    {
        $reports = $this->reports($filters);
        $attempts = $this->includesAttempts($filters) ? $this->attempts($filters) : null;

        if ($reports === null && $attempts === null) {
            // Un filtro sin resultados posibles (p. ej. tipo AJENO con estado APROBADO) devuelve un conjunto vacío.
            return $this->attempts($filters)->whereRaw('1 = 0');
        }

        if ($reports === null) {
            return $attempts;
        }

        return $attempts === null ? $reports : $reports->unionAll($attempts);
    }

    private function reports(array $filters): ?Builder
    {
        $type = isset($filters['tipo']) ? (string) $filters['tipo'] : null;
        $state = $filters['estado'] ?? null;

        if ($type === self::ALIEN_TYPE || $state === self::NOT_REPORTED) {
            return null;
        }

        $query = DB::table('reporte_estudiante as re')
            ->join('examen as ex', 'ex.id_examen', '=', 're.id_examen')
            ->whereNotNull('re.id_tipo_falta')
            ->selectRaw("'REPORTE' AS origen, re.id_reporte_est::bigint AS id, re.fecha_reporte AS fecha")
            ->selectRaw($this->commonColumns('re'))
            ->selectRaw('re.id_tipo_falta AS id_tipo')
            ->selectRaw('(SELECT tf.nombre FROM tipo_falta tf WHERE tf.id_falta = re.id_tipo_falta)::text AS tipo')
            ->selectRaw('re.estado::text AS estado')
            ->when($type !== null, fn ($q) => $q->where('re.id_tipo_falta', (int) $type))
            ->when($state !== null, fn ($q) => $q->where('re.estado', $state));

        $this->whereInRange($query, 're.fecha_reporte', $filters);
        $this->whereAcademic($query, $filters);

        return $query;
    }

    private function attempts(array $filters): Builder
    {
        $query = DB::table('intento_ingreso as ii')
            ->join('examen as ex', 'ex.id_examen', '=', 'ii.id_examen')
            ->where('ii.motivo', self::ALIEN_REASON)
            ->whereNotExists(fn ($reported) => $reported->selectRaw('1')
                ->from('reporte_estudiante as rep')
                ->whereColumn('rep.id_intento', 'ii.id_intento'))
            ->selectRaw("'INTENTO' AS origen, ii.id_intento::bigint AS id, ii.registrado_en AS fecha")
            ->selectRaw($this->commonColumns('ii'))
            ->selectRaw('NULL::integer AS id_tipo, ?::text AS tipo, ?::text AS estado', [
                self::ALIEN_LABEL,
                self::NOT_REPORTED,
            ]);

        $this->whereInRange($query, 'ii.registrado_en', $filters);
        $this->whereAcademic($query, $filters);

        return $query;
    }

    private function includesAttempts(array $filters): bool
    {
        $type = isset($filters['tipo']) ? (string) $filters['tipo'] : null;
        $state = $filters['estado'] ?? null;

        return ($type === null || $type === self::ALIEN_TYPE) && ($state === null || $state === self::NOT_REPORTED);
    }

    /**
     * Columnas comunes a las dos fuentes. El estudiante y la carrera salen de subconsultas para no sumar JOINs:
     * cada fuente solo se une con su examen.
     */
    private function commonColumns(string $source): string
    {
        $student = "FROM estudiante e WHERE e.id_estudiante = {$source}.id_estudiante";

        return "(SELECT e.cod_sis {$student})::text AS cod_sis, "
            . "(SELECT CONCAT_WS(' ', e.nombre, e.apellido_paterno, e.apellido_materno) {$student})::text"
            . ' AS estudiante, '
            . '(SELECT ca.nombre FROM carrera ca WHERE ca.id_carrera = ex.id_carrera)::text AS carrera, '
            . 'ex.id_carrera::integer AS id_carrera, '
            . '(SELECT fa.nombre FROM facultad fa JOIN carrera cf ON cf.id_facultad = fa.id_facultad '
            . 'WHERE cf.id_carrera = ex.id_carrera)::text AS facultad, '
            . 'ex.nombre_examen::text AS examen';
    }

    private function whereAcademic(Builder $query, array $filters): void
    {
        $query->when($filters['facultad'] ?? null, fn ($q, $faculty) => $q->whereIn(
            'ex.id_carrera',
            fn ($careers) => $careers->select('id_carrera')->from('carrera')->where('id_facultad', $faculty)
        ))
            ->when($filters['carrera'] ?? null, fn ($q, $career) => $q->where('ex.id_carrera', $career));
    }

    /**
     * Intervalo semiabierto [desde, hasta + 1 día) en hora de La Paz, en UTC con desfase explícito para que el
     * resultado no dependa de la zona horaria de la sesión de PostgreSQL.
     */
    private function whereInRange(Builder $query, string $column, array $filters): void
    {
        $timezone = $this->timezone();
        $from = Carbon::parse($filters['desde'], $timezone)->startOfDay();
        $until = Carbon::parse($filters['hasta'], $timezone)->addDay()->startOfDay();

        $query->where($column, '>=', $from->utc()->format('Y-m-d H:i:sP'))
            ->where($column, '<', $until->utc()->format('Y-m-d H:i:sP'));
    }

    private function present(object $row): array
    {
        return [
            'origen' => $row->origen,
            'id' => (int) $row->id,
            'fecha' => Carbon::parse($row->fecha)->setTimezone($this->timezone())->format('d/m/Y H:i'),
            'cod_sis' => $row->cod_sis,
            'estudiante' => trim((string) $row->estudiante),
            'carrera' => $row->carrera,
            'id_carrera' => $row->id_carrera === null ? null : (int) $row->id_carrera,
            'facultad' => $row->facultad,
            'examen' => $row->examen,
            'id_tipo' => $row->id_tipo === null ? null : (int) $row->id_tipo,
            'tipo' => $row->tipo,
            'estado' => $row->estado,
            'estado_etiqueta' => self::STATE_LABELS[$row->estado] ?? $row->estado,
        ];
    }

    private function timezone(): string
    {
        return (string) config('sciem.zona_horaria', 'America/La_Paz');
    }
}
