<?php

namespace Database\Seeders\TestData;

use App\Support\Identity\CiFingerprint;
use Carbon\Carbon;
use Database\Seeders\Support\LocalDatabaseGuard;
use Database\Seeders\TestData\TestDataIds as Ids;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Escenarios de QA del Sprint 6. Cubre HU-067 (auxiliares temporales de un examen).
 *
 * Primero carga TestDataSeeder y después agrega, con datos ficticios, un docente Invitado que es dueño de tres
 * exámenes. Se ejecuta a mano, solo en una base local:
 *
 *     php artisan db:seed --class="Database\Seeders\TestData\Sprint6QaSeeder"
 *
 * Docente: Gabriela Terrazas Lugo (INV0067, contraseña «password»). No tiene grupos, así que no hay auxiliares de
 * grupo sugeridos: la única forma de contar con ayuda en la puerta es crear una cuenta temporal.
 *
 *   - «HU-067 Parcial de hoy» (9831): PROGRAMADO, se rinde hoy en los ambientes 691A y 691B. Sirve para crear un
 *     temporal (hay que elegir ambiente) y tiene tres cuentas: Marta Quispe (TMP9001, 691A, activa), Julio Mamani
 *     (TMP9002, 691B, activa) y Ana Flores (TMP9003, desactivada por la docente).
 *   - «HU-067 Examen de ayer» (9832): FINALIZADO, solo lectura. Su cuenta, Beto Rojas (TMP9004), quedó Vencida.
 *   - «HU-067 Examen cancelado» (9833): CANCELADO, con una cuenta cerrada con el motivo «Examen cancelado»
 *     (Carla Vargas, TMP9005).
 *
 * Todas las contraseñas de las cuentas temporales son «password». Las fechas se calculan al sembrar (hoy y ayer,
 * hora de La Paz), así que conviene volver a sembrar al día siguiente. Volver a correrlo devuelve los tres exámenes
 * y sus cuentas a su estado inicial; la bitácora no se toca.
 *
 * Ids propios en el rango 9000–9999, sin pisar los de TestDataIds ni los de los otros seeders de QA.
 */
class Sprint6QaSeeder extends Seeder
{
    // usuario.id_usuario
    public const TEACHER_GUEST = '00000000-0000-4000-8000-000000000201';
    public const TEMP_MARTA = '00000000-0000-4000-8000-000000000211';
    public const TEMP_JULIO = '00000000-0000-4000-8000-000000000212';
    public const TEMP_ANA = '00000000-0000-4000-8000-000000000213';
    public const TEMP_BETO = '00000000-0000-4000-8000-000000000214';
    public const TEMP_CARLA = '00000000-0000-4000-8000-000000000215';

    // examen.id_examen
    public const EXAM_TODAY = 9831;
    public const EXAM_YESTERDAY = 9832;
    public const EXAM_CANCELLED = 9833;

    private const ROOM_691A = 9601;
    private const ROOM_691B = 9602;

    private const TIMEZONE = 'America/La_Paz';

    public function run()
    {
        LocalDatabaseGuard::assertLocal(static::class);

        $this->call(TestDataSeeder::class);

        DB::transaction(function () {
            $this->seedTeacher();
            $this->seedExams();
            $this->seedTemporaryAssistants();
        });
    }

    private function seedTeacher(): void
    {
        DB::table('usuario')->upsert([[
            'id_usuario' => self::TEACHER_GUEST,
            'nombre' => 'Gabriela',
            'apellido_paterno' => 'Terrazas',
            'apellido_materno' => 'Lugo',
            'correo' => 'gabriela.terrazas@sciem.test',
            'contrasenia' => Ids::PASSWORD_HASH,
            'cod_sis' => 'INV0067',
            'estado' => 'ACTIVO',
        ]], ['id_usuario']);

        $roleId = DB::table('rol')->where('nombre_rol', 'Invitado')->value('id_rol');

        DB::table('usuario_rol')->where('id_usuario', self::TEACHER_GUEST)->delete();
        DB::table('usuario_rol')->insert([
            'id_usuario' => self::TEACHER_GUEST,
            'id_rol' => $roleId,
            'fecha_inicio' => '2026-02-02 08:00:00-04',
            'fecha_fin' => null,
        ]);
    }

    private function seedExams(): void
    {
        $today = Carbon::now(self::TIMEZONE)->toDateString();
        $yesterday = Carbon::now(self::TIMEZONE)->subDay()->toDateString();

        DB::table('examen')->upsert([
            $this->exam(self::EXAM_TODAY, 'HU-067 Parcial de hoy', $today, 'PROGRAMADO'),
            $this->exam(self::EXAM_YESTERDAY, 'HU-067 Examen de ayer', $yesterday, 'FINALIZADO'),
            $this->exam(self::EXAM_CANCELLED, 'HU-067 Examen cancelado', $today, 'CANCELADO'),
        ], ['id_examen']);

        $examIds = [self::EXAM_TODAY, self::EXAM_YESTERDAY, self::EXAM_CANCELLED];

        DB::table('examen_ambiente')->whereIn('id_examen', $examIds)->delete();
        DB::table('examen_ambiente')->insert([
            ['id_examen' => self::EXAM_TODAY, 'id_ambiente' => self::ROOM_691A],
            ['id_examen' => self::EXAM_TODAY, 'id_ambiente' => self::ROOM_691B],
            ['id_examen' => self::EXAM_YESTERDAY, 'id_ambiente' => self::ROOM_691A],
            ['id_examen' => self::EXAM_CANCELLED, 'id_ambiente' => self::ROOM_691A],
        ]);
    }

    private function seedTemporaryAssistants(): void
    {
        $examIds = [self::EXAM_TODAY, self::EXAM_YESTERDAY, self::EXAM_CANCELLED];
        $userIds = [self::TEMP_MARTA, self::TEMP_JULIO, self::TEMP_ANA, self::TEMP_BETO, self::TEMP_CARLA];
        $roleId = DB::table('rol')->where('nombre_rol', 'Auxiliar temporal')->value('id_rol');
        $now = Carbon::now(self::TIMEZONE);
        $closed = $now->copy()->subHour()->toDateTimeString() . '-04';
        $yesterdayEnd = $now->copy()->subDay()->setTime(23, 59, 59)->toDateTimeString() . '-04';

        // Se borra de hijos a padres: perfil, rol, vínculo con el examen y, al final, la cuenta.
        DB::table('auxiliar_temporal')->whereIn('id_usuario', $userIds)->delete();
        DB::table('usuario_rol')->whereIn('id_usuario', $userIds)->delete();
        DB::table('examen_auxiliar')->whereIn('id_usuario', $userIds)->delete();

        DB::table('usuario')->upsert([
            $this->account(self::TEMP_MARTA, 'Marta', 'Quispe', 'TMP9001', 'ACTIVO'),
            $this->account(self::TEMP_JULIO, 'Julio', 'Mamani', 'TMP9002', 'ACTIVO'),
            $this->account(self::TEMP_ANA, 'Ana', 'Flores', 'TMP9003', 'INACTIVO'),
            $this->account(self::TEMP_BETO, 'Beto', 'Rojas', 'TMP9004', 'INACTIVO'),
            $this->account(self::TEMP_CARLA, 'Carla', 'Vargas', 'TMP9005', 'INACTIVO'),
        ], ['id_usuario']);

        // [usuario, examen, ambiente, CI, teléfono, fecha_fin, motivo_fin]
        $rows = [
            [self::TEMP_MARTA, self::EXAM_TODAY, self::ROOM_691A, '8456123', '70123456', null, null],
            [self::TEMP_JULIO, self::EXAM_TODAY, self::ROOM_691B, '9123456', null, null, null],
            [self::TEMP_ANA, self::EXAM_TODAY, self::ROOM_691A, '7345678', null, $closed, 'DESACTIVADO'],
            [self::TEMP_BETO, self::EXAM_YESTERDAY, self::ROOM_691A, '6234567', null, $yesterdayEnd, 'VENCIDO'],
            [self::TEMP_CARLA, self::EXAM_CANCELLED, self::ROOM_691A, '5123456', null, $closed, 'EXAMEN_CANCELADO'],
        ];

        foreach ($rows as [$userId, $examId, $roomId, $idCard, $phone, $endedAt, $reason]) {
            DB::table('examen_auxiliar')->insert([
                'id_examen' => $examId,
                'id_usuario' => $userId,
                'id_usuario_docente_habilita' => self::TEACHER_GUEST,
                'id_ambiente' => $roomId,
                'tipo' => 'TEMPORAL',
            ]);

            DB::table('auxiliar_temporal')->insert([
                'id_usuario' => $userId,
                'id_examen' => $examId,
                'ci_hmac' => app(CiFingerprint::class)->ofText($idCard),
                'telefono' => $phone,
                'fecha_fin' => $endedAt,
                'motivo_fin' => $reason,
            ]);

            DB::table('usuario_rol')->insert([
                'id_usuario' => $userId,
                'id_rol' => $roleId,
                'fecha_inicio' => $now->copy()->subDay()->toDateTimeString() . '-04',
                'fecha_fin' => $endedAt,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function exam(int $id, string $name, string $date, string $status): array
    {
        return [
            'id_examen' => $id,
            'nombre_examen' => $name,
            'fecha' => $date,
            'hora_inicio' => '20:00:00',
            'hora_fin' => '22:00:00',
            'duracion' => 120,
            'normas' => 'Datos ficticios para desarrollo. Presentar identificación.',
            'id_tipo_examen' => 9701,
            'id_carrera' => Ids::CAREER_SYSTEMS,
            'id_materia' => Ids::SUBJECT_CALCULUS,
            'id_usuario_docente' => self::TEACHER_GUEST,
            'estado' => $status,
            'ingreso_abierto_en' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function account(string $id, string $name, string $paternal, string $code, string $status): array
    {
        return [
            'id_usuario' => $id,
            'nombre' => $name,
            'apellido_paterno' => $paternal,
            'apellido_materno' => null,
            'correo' => strtolower($code) . '@temporal.sciem.invalid',
            'contrasenia' => Ids::PASSWORD_HASH,
            'cod_sis' => $code,
            'estado' => $status,
        ];
    }
}
