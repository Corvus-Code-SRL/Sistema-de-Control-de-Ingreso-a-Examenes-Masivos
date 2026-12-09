<?php

namespace Tests\Feature\Seeders;

use App\Support\FaultTypeCatalog;
use App\Support\FaultTypeContext;
use Database\Seeders\IncidentTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IncidentTypeSeederTest extends TestCase
{
    use DatabaseTransactions;

    private const EXPECTED = [
        FaultTypeContext::ENTRY => [
            'Documento de identidad falso',
            'Ingreso al aula sin permiso',
            'Intento de ingreso indebido',
            'Sin documento de identidad',
        ],
        FaultTypeContext::IN_PROGRESS => [
            'Abandono del ambiente',
            'Agresión o amenaza',
            'Comunicación no autorizada',
            'Copia en examen',
            'Uso de celular o dispositivo',
        ],
        FaultTypeContext::BOTH => [
            'Desacato a indicaciones',
            'Material no permitido',
            'Otra falta',
            'Suplantación de identidad',
        ],
    ];

    private function snapshot(): array
    {
        return DB::table('tipo_falta')->orderBy('id_falta')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function row(string $name): ?object
    {
        return DB::table('tipo_falta')->where('nombre', $name)->first();
    }

    private function insert(string $name, array $attributes = []): int
    {
        return DB::table('tipo_falta')->insertGetId(['nombre' => $name] + $attributes, 'id_falta');
    }

    public function test_deja_activos_exactamente_los_trece_tipos_agrupados_por_contexto(): void
    {
        $this->seed(IncidentTypeSeeder::class);

        $this->assertSame(13, DB::table('tipo_falta')->count());
        $this->assertSame(13, DB::table('tipo_falta')->where('activo', true)->count());

        foreach (self::EXPECTED as $context => $names) {
            $this->assertEqualsCanonicalizing(
                $names,
                DB::table('tipo_falta')->where('contexto', $context)->pluck('nombre')->all(),
                $context
            );
        }

        $this->assertSame(
            ['Otra falta'],
            DB::table('tipo_falta')->where('es_otra', true)->pluck('nombre')->all()
        );
    }

    public function test_los_nombres_del_catalogo_caben_en_la_columna(): void
    {
        foreach (FaultTypeCatalog::TYPES as $type) {
            $this->assertLessThanOrEqual(30, mb_strlen($type['nombre']), $type['nombre']);
        }
    }

    public function test_dos_ejecuciones_dejan_lo_mismo(): void
    {
        $this->seed(IncidentTypeSeeder::class);
        $afterFirst = $this->snapshot();

        $this->seed(IncidentTypeSeeder::class);

        $this->assertSame($afterFirst, $this->snapshot());
    }

    public function test_desactiva_sin_borrar_lo_que_no_esta_en_el_catalogo(): void
    {
        $retired = $this->insert('Conducta indebida', ['descripcion' => 'Descripción anterior.']);
        $manual = $this->insert('Tipo agregado a mano', ['es_otra' => true]);

        $this->seed(IncidentTypeSeeder::class);

        foreach ([$retired => 'Conducta indebida', $manual => 'Tipo agregado a mano'] as $id => $name) {
            $row = DB::table('tipo_falta')->where('id_falta', $id)->first();
            $this->assertSame($name, $row->nombre);
            $this->assertFalse($row->activo);
            $this->assertFalse($row->es_otra);
        }
        $this->assertSame(13, DB::table('tipo_falta')->where('activo', true)->count());
        $this->assertSame(15, DB::table('tipo_falta')->count());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public function handWrittenNames(): array
    {
        return [
            'otras mayúsculas' => ['COPIA EN EXAMEN', 'Copia en examen'],
            'sin tildes' => ['Suplantacion de identidad', 'Suplantación de identidad'],
            'espacios sobrantes' => ['  Otra falta  ', 'Otra falta'],
            'todo a la vez' => [' agresion O Amenaza ', 'Agresión o amenaza'],
        ];
    }

    /** @dataProvider handWrittenNames */
    public function test_una_fila_casi_igual_toma_el_nombre_oficial_sin_duplicarse(
        string $written,
        string $official
    ): void {
        $id = $this->insert($written);

        $this->seed(IncidentTypeSeeder::class);

        $this->assertSame($id, $this->row($official)->id_falta);
        $this->assertSame(13, DB::table('tipo_falta')->count());
    }

    public function test_con_la_fila_exacta_y_una_variante_conserva_la_exacta_y_desactiva_la_otra(): void
    {
        $variant = $this->insert('copia en examen');
        $exact = $this->insert('Copia en examen');

        $this->seed(IncidentTypeSeeder::class);

        $this->assertSame($exact, $this->row('Copia en examen')->id_falta);
        $this->assertTrue($this->row('Copia en examen')->activo);
        $this->assertSame($variant, $this->row('copia en examen')->id_falta);
        $this->assertFalse($this->row('copia en examen')->activo);
    }

    public function test_revierte_un_cambio_hecho_a_mano(): void
    {
        $this->seed(IncidentTypeSeeder::class);
        DB::table('tipo_falta')->where('nombre', 'Copia en examen')
            ->update(['activo' => false, 'contexto' => FaultTypeContext::ENTRY]);

        $this->seed(IncidentTypeSeeder::class);

        $this->assertTrue($this->row('Copia en examen')->activo);
        $this->assertSame(FaultTypeContext::IN_PROGRESS, $this->row('Copia en examen')->contexto);
    }

    public function test_no_pisa_la_descripcion_de_una_fila_existente(): void
    {
        $this->insert('Copia en examen', ['descripcion' => 'Descripción del equipo.']);

        $this->seed(IncidentTypeSeeder::class);

        $this->assertSame('Descripción del equipo.', $this->row('Copia en examen')->descripcion);
    }
}
