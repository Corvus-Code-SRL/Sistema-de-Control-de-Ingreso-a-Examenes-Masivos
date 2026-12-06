<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Guarda lo que creó el poblado completo (cuentas, ambientes, grupos y estudiantes con su CI) en
 * storage/app/demo/contexto.json, ignorado por git, para que --solo-hoy rehaga los exámenes de hoy sin recorrer
 * otra vez la base. Solo datos demo.
 */
final class DemoContextStore
{
    public static function path(): string
    {
        return storage_path('app/demo/contexto.json');
    }

    /** @param array<string, int> $fixedGroups */
    public static function save(DemoContext $context, array $fixedGroups): void
    {
        File::ensureDirectoryExists(dirname(self::path()));
        File::put(self::path(), json_encode([
            'accounts' => array_map(fn (User $user) => $user->id_usuario, $context->accounts),
            'teachers' => array_map(fn (User $user) => $user->id_usuario, $context->teachers),
            'assistants' => array_map(fn (User $user) => $user->id_usuario, $context->assistants),
            'rooms' => $context->rooms,
            'capacity' => $context->capacity,
            'groups' => $context->groups,
            'students' => $context->students,
            'fixed_groups' => $fixedGroups,
        ], JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, int> grupos fijos (calc1, bd1, intro1…) */
    public static function load(DemoContext $context): array
    {
        if (! File::exists(self::path())) {
            throw new RuntimeException('Falta ' . self::path() . ': corra primero sciem:poblar-demo completo.');
        }

        $data = json_decode(File::get(self::path()), true, 512, JSON_THROW_ON_ERROR);
        $users = User::query()
            ->whereIn('id_usuario', array_merge(
                array_values($data['accounts']),
                $data['teachers'],
                $data['assistants']
            ))
            ->get()
            ->keyBy('id_usuario');

        $context->accounts = array_map(fn (string $id) => $users[$id], $data['accounts']);
        $context->teachers = array_map(fn (string $id) => $users[$id], $data['teachers']);
        $context->assistants = array_map(fn (string $id) => $users[$id], $data['assistants']);
        $context->rooms = $data['rooms'];
        $context->capacity = array_map('intval', $data['capacity']);
        $context->groups = $data['groups'];
        $context->students = $data['students'];

        return $data['fixed_groups'];
    }
}
