<?php

namespace Tests\Concerns;

use App\Models\Role;
use App\Models\User;
use App\Support\RecordStatus;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Cuentas de auxiliares temporales (HU-067) sobre un examen con dos ambientes (691A y 692B).
 *
 * Se escriben directo en las tablas para que estas pruebas no dependan de los endpoints de creación.
 */
trait SeedsTemporaryAssistants
{
    use SeedsExamAssistants;

    protected string $temporaryPassword = 'Clave2026xyz';

    private int $temporaryCounter = 0;

    protected function seedTemporaryAssistants(): void
    {
        $this->seedExamAssistants();
        $this->seed([UserSeeder::class, RoleSeeder::class]);
    }

    /**
     * @param  array<string, mixed>  $profile  sobrescribe campos de auxiliar_temporal
     */
    protected function createTemporaryAssistant(
        int $examId,
        ?int $classroomId = null,
        array $profile = [],
        string $status = RecordStatus::ACTIVE
    ): User {
        $this->temporaryCounter++;
        $number = 1000 + $this->temporaryCounter;

        $user = User::create([
            'nombre' => 'Temporal',
            'apellido_paterno' => 'Prueba' . $number,
            'correo' => 'tmp' . $number . '@temporal.sciem.invalid',
            'contrasenia' => Hash::make($this->temporaryPassword),
            'cod_sis' => 'TMP' . $number,
            'estado' => $status,
            'debe_cambiar_contrasenia' => false,
        ]);

        DB::table('usuario_rol')->insert([
            'id_usuario' => $user->id_usuario,
            'id_rol' => (int) Role::where('nombre_rol', Role::AUXILIAR_TEMPORAL)->value('id_rol'),
            'fecha_inicio' => now()->subDay(),
        ]);

        DB::table('examen_auxiliar')->insert([
            'id_examen' => $examId,
            'id_usuario' => $user->id_usuario,
            'id_usuario_docente_habilita' => $this->docenteId,
            'fecha_habilitacion' => now(),
            'id_ambiente' => $classroomId ?? $this->aulaId,
            'tipo' => 'TEMPORAL',
        ]);

        DB::table('auxiliar_temporal')->insert(array_merge([
            'id_usuario' => $user->id_usuario,
            'id_examen' => $examId,
            'ci_hmac' => $this->ciHash((string) (7000000 + $this->temporaryCounter)),
        ], $profile));

        return $user;
    }

    protected function loginAs(string $code, ?string $password = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/login', [
            'cod_sis' => $code,
            'password' => $password ?? $this->temporaryPassword,
        ]);
    }

    /** Cada petición con token resuelve la sesión desde cero, como en producción. */
    protected function withBearer(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }
}
