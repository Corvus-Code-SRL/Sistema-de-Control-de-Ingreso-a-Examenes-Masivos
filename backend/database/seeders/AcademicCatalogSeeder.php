<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga el catálogo académico (facultad, carrera, materia y materia_carrera) desde el SQL
 * generado con generar_catalogo_academico.py. Se puede ejecutar varias veces: no duplica
 * ni modifica las filas existentes.
 */
class AcademicCatalogSeeder extends Seeder
{
    private const DATA_FILE = 'data/catalogo_academico.sql';

    /** Tablas con identidad que el catálogo llena sin id (materia_carrera tiene clave compuesta, sin secuencia). */
    private const IDENTITY_COLUMNS = [
        'facultad' => 'id_facultad',
        'carrera' => 'id_carrera',
        'materia' => 'id_materia',
    ];

    public function run(): void
    {
        $path = database_path(self::DATA_FILE);

        if (! is_file($path)) {
            throw new RuntimeException("No existe el archivo del catálogo académico: {$path}");
        }

        DB::transaction(function () use ($path): void {
            DB::unprepared(file_get_contents($path));
            $this->syncSequences();
        });
    }

    /**
     * ON CONFLICT DO NOTHING gasta un valor de la secuencia por cada fila propuesta, se inserte o no. Sin este
     * ajuste, cada ejecución la adelantaría hasta alcanzar los ids fijos de los datos de prueba (9000 en adelante).
     * Se deja en el máximo actual, de modo que el siguiente id sea máximo + 1.
     */
    private function syncSequences(): void
    {
        foreach (self::IDENTITY_COLUMNS as $table => $column) {
            DB::select(
                "SELECT setval(pg_get_serial_sequence('public.{$table}', '{$column}'),
                    COALESCE((SELECT MAX({$column}) FROM public.{$table}), 1),
                    (SELECT MAX({$column}) FROM public.{$table}) IS NOT NULL)"
            );
        }
    }
}
