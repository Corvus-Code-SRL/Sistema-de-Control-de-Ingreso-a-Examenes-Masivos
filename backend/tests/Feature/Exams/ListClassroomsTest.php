<?php

namespace Tests\Feature\Exams;

use App\Models\Classroom;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

class ListClassroomsTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsSecurityAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSecurityAccounts();
    }

    /** @test */
    public function un_administrador_consulta_el_catalogo_de_ambientes()
    {
        Classroom::create([
            'nro_aula' => 'Aula 101',
            'capacidad' => 30,
            'ubicacion' => 'Modulo A',
            'estado' => 'ACTIVO',
        ]);

        $this->getJson('/api/ambientes')
            ->assertOk()
            ->assertJsonPath('data.0.nro_aula', 'Aula 101');
    }

    /** @test */
    public function el_catalogo_se_pagina_de_a_diez_en_orden_alfabetico()
    {
        foreach (range(1, 23) as $number) {
            Classroom::create([
                'nro_aula' => sprintf('Aula %02d', $number),
                'capacidad' => 30,
                'ubicacion' => 'Modulo A',
                'estado' => 'ACTIVO',
            ]);
        }

        $this->getJson('/api/ambientes')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.nro_aula', 'Aula 01')
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 23)
            ->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/ambientes?page=3')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.nro_aula', 'Aula 21');
    }

    /** @test */
    public function el_cliente_no_puede_cambiar_el_tamanio_de_pagina()
    {
        foreach (range(1, 12) as $number) {
            Classroom::create([
                'nro_aula' => sprintf('Sala %02d', $number),
                'capacidad' => 20,
                'ubicacion' => 'Modulo B',
                'estado' => 'ACTIVO',
            ]);
        }

        $this->getJson('/api/ambientes?per_page=50')->assertOk()->assertJsonCount(10, 'data');
    }

    /** @test */
    public function rechaza_una_pagina_invalida()
    {
        $this->getJson('/api/ambientes?page=0')->assertStatus(422);
        $this->getJson('/api/ambientes?page=abc')->assertStatus(422);
    }

    /** @test */
    public function rechaza_la_consulta_de_un_docente()
    {
        $docente = User::factory()->create();
        $this->giveRole($docente, Role::DOCENTE);
        $this->actAs($docente);

        $this->getJson('/api/ambientes')->assertForbidden();
    }
}
