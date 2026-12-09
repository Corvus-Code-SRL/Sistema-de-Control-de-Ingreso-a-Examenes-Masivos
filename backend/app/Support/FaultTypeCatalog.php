<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Catálogo oficial de tipos de falta y su sincronización con public.tipo_falta. Es la única fuente de verdad: lo usan
 * la migración y IncidentTypeSeeder, que el despliegue ejecuta en cada `up`, así que un cambio hecho a mano en la
 * base se revierte.
 *
 * Nunca borra: lo que no está en la lista se desactiva y los reportes antiguos conservan su tipo y su nombre.
 */
final class FaultTypeCatalog
{
    /** El nombre no pasa de 30 caracteres (tipo_falta.nombre). `otra` marca la opción que va al final. */
    public const TYPES = [
        [
            'nombre' => 'Sin documento de identidad',
            'contexto' => FaultTypeContext::ENTRY,
            'descripcion' => 'Se presenta al ingreso sin un documento que acredite su identidad.',
        ],
        [
            'nombre' => 'Intento de ingreso indebido',
            'contexto' => FaultTypeContext::ENTRY,
            'descripcion' => 'Intenta ingresar a un examen, aula u horario que no le corresponde.',
        ],
        [
            'nombre' => 'Ingreso al aula sin permiso',
            'contexto' => FaultTypeContext::ENTRY,
            'descripcion' => 'Entra al aula sin pasar por el control de ingreso o sin autorización.',
        ],
        [
            'nombre' => 'Documento de identidad falso',
            'contexto' => FaultTypeContext::ENTRY,
            'descripcion' => 'Presenta un documento de identidad adulterado o falsificado.',
        ],
        [
            'nombre' => 'Copia en examen',
            'contexto' => FaultTypeContext::IN_PROGRESS,
            'descripcion' => 'Uso de apuntes, comunicación con otros estudiantes o copia de respuestas.',
        ],
        [
            'nombre' => 'Uso de celular o dispositivo',
            'contexto' => FaultTypeContext::IN_PROGRESS,
            'descripcion' => 'Usa un celular, reloj inteligente u otro dispositivo durante el examen.',
        ],
        [
            'nombre' => 'Comunicación no autorizada',
            'contexto' => FaultTypeContext::IN_PROGRESS,
            'descripcion' => 'Habla, hace señas o intercambia mensajes con otra persona durante el examen.',
        ],
        [
            'nombre' => 'Abandono del ambiente',
            'contexto' => FaultTypeContext::IN_PROGRESS,
            'descripcion' => 'Sale del ambiente del examen sin autorización.',
        ],
        [
            'nombre' => 'Agresión o amenaza',
            'contexto' => FaultTypeContext::IN_PROGRESS,
            'descripcion' => 'Agrede o amenaza a otro estudiante o al personal del examen.',
        ],
        [
            'nombre' => 'Suplantación de identidad',
            'contexto' => FaultTypeContext::BOTH,
            'descripcion' => 'Rendir el examen en nombre de otra persona.',
        ],
        [
            'nombre' => 'Material no permitido',
            'contexto' => FaultTypeContext::BOTH,
            'descripcion' => 'Posesión o uso de material, dispositivos o ayudas no autorizados.',
        ],
        [
            'nombre' => 'Desacato a indicaciones',
            'contexto' => FaultTypeContext::BOTH,
            'descripcion' => 'No cumple las indicaciones del personal del examen o altera el orden.',
        ],
        [
            'nombre' => 'Otra falta',
            'contexto' => FaultTypeContext::BOTH,
            'descripcion' => 'Falta que no corresponde a ningún otro tipo; detállela en la descripción.',
            'otra' => true,
        ],
    ];

    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n',
    ];

    /**
     * Deja activos exactamente los tipos de la lista. Una fila escrita con otras mayúsculas, sin tildes o con
     * espacios sobrantes se reconoce como la misma y toma el nombre oficial, en vez de duplicarse. La descripción
     * de una fila existente no se toca. Es idempotente.
     */
    public static function sync(): void
    {
        DB::transaction(function (): void {
            $rows = DB::table('tipo_falta')->orderBy('id_falta')->get(['id_falta', 'nombre'])
                ->groupBy(fn (object $row): string => self::comparable($row->nombre));
            $official = [];

            foreach (self::TYPES as $type) {
                $matches = $rows->get(self::comparable($type['nombre']), collect());
                // Si ya existe con el nombre exacto, es esa: renombrar otra chocaría con la restricción UNIQUE.
                $row = $matches->firstWhere('nombre', $type['nombre']) ?? $matches->first();
                $attributes = [
                    'nombre' => $type['nombre'],
                    'contexto' => $type['contexto'],
                    'activo' => true,
                    'es_otra' => $type['otra'] ?? false,
                ];

                if ($row === null) {
                    $official[] = DB::table('tipo_falta')->insertGetId(
                        $attributes + ['descripcion' => $type['descripcion']],
                        'id_falta'
                    );

                    continue;
                }

                DB::table('tipo_falta')->where('id_falta', $row->id_falta)->update($attributes);
                $official[] = $row->id_falta;
            }

            DB::table('tipo_falta')->whereNotIn('id_falta', $official)
                ->update(['activo' => false, 'es_otra' => false]);
        });
    }

    /** Nombre sin mayúsculas, tildes ni espacios en los extremos. */
    private static function comparable(string $name): string
    {
        $lower = mb_strtolower((string) preg_replace('/^\s+|\s+$/u', '', $name), 'UTF-8');

        // El segundo paso quita las tildes escritas como carácter combinado aparte.
        return (string) preg_replace('/\p{Mn}/u', '', strtr($lower, self::ACCENTS));
    }
}
