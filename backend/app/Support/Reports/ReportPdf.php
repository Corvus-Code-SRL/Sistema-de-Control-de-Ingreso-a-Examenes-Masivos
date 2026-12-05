<?php

namespace App\Support\Reports;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/**
 * Genera el PDF de un reporte de salida con el formato estándar (docs/reports/formato-estandar.md):
 * hoja carta vertical, logo de SCIEM, título centrado, datos de auditoría y pie en todas las hojas.
 *
 * Todos los reportes usan la misma vista (reports.standard); cada Service solo arma su encabezado y su cuerpo.
 */
class ReportPdf
{
    private const VIEW = 'reports.standard';

    private const LOGO = 'reports/sciem-logo.png';

    private const MEMORY_LIMIT = '512M';

    private const MEMORY_LIMIT_BYTES = 536870912;

    private const TIME_LIMIT_SECONDS = 120;

    /**
     * Datos que recibe la vista. El usuario llega como argumento (los Services no leen la sesión).
     *
     * @param array{titulo: string, subtitulo: string, rango?: string|null,
     *              parametros: array<int, array<string, string>>} $header
     *        parametros: una fila por renglón, cada fila ['FACULTAD' => 'Todas', ...]
     */
    public function document(array $header, ReportBuilder $body, ?string $userId): array
    {
        $parameterRows = count($header['parametros']);

        return [
            'titulo' => $header['titulo'],
            'subtitulo' => $header['subtitulo'],
            'rango' => $header['rango'] ?? null,
            'parametros' => $header['parametros'],
            'sello' => $this->stamp($userId),
            'logo' => $this->logo(),
            'alto_cuerpo' => ReportLayout::bodyHeight($parameterRows),
            'paginas' => ReportLayout::paginate($body->lines(), $parameterRows),
        ];
    }

    /** @return array{nombre_archivo: string, contenido: string} */
    public function render(array $document, string $fileName): array
    {
        $this->allowHeavyGeneration();

        $content = Pdf::loadView(self::VIEW, ['report' => $document])
            ->setPaper(ReportLayout::PAPER, 'portrait')
            ->output();

        return ['nombre_archivo' => $fileName, 'contenido' => $content];
    }

    public function html(array $document): string
    {
        return view(self::VIEW, ['report' => $document])->render();
    }

    /** Fecha y hora de La Paz y el código SIS de quien genera el reporte. */
    private function stamp(?string $userId): array
    {
        $now = Carbon::now((string) config('sciem.zona_horaria', 'America/La_Paz'));
        $code = $userId === null ? null : User::query()->whereKey($userId)->value('cod_sis');

        return [
            'fecha' => $now->format('d/m/Y'),
            'hora' => $now->format('H:i'),
            'usuario' => $code ?? '—',
        ];
    }

    /** Logotipo horizontal a color (docs/branding/logo). Se incrusta para no depender del chroot de dompdf. */
    private function logo(): ?string
    {
        $path = resource_path(self::LOGO);

        return is_file($path) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($path)) : null;
    }

    /**
     * Un reporte grande agota los 128 MB habituales de PHP dentro de dompdf. El ajuste dura lo que la petición.
     * El tiempo solo se amplía si PHP tiene un límite menor: en consola es 0 (sin tope) y no se toca.
     */
    private function allowHeavyGeneration(): void
    {
        $current = (string) ini_get('memory_limit');

        if ($current !== '-1' && $this->toBytes($current) < self::MEMORY_LIMIT_BYTES) {
            ini_set('memory_limit', self::MEMORY_LIMIT);
        }

        $maxExecutionTime = (int) ini_get('max_execution_time');

        if ($maxExecutionTime !== 0 && $maxExecutionTime < self::TIME_LIMIT_SECONDS) {
            set_time_limit(self::TIME_LIMIT_SECONDS);
        }
    }

    private function toBytes(string $value): int
    {
        $number = (int) $value;

        return match (strtoupper(substr(trim($value), -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
