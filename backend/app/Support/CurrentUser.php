<?php

namespace App\Support;

/**
 * Resuelve la cuenta autenticada por Sanctum en las rutas protegidas.
 * Sin sesión, `id()` devuelve `null` y `teacherId()` devuelve `''`.
 * El login y las dos rutas de registro de identidad se declaran fuera de `auth:sanctum`.
 * RoutesRequireAuthenticationTest comprueba esas tres excepciones.
 *
 * REGLA: los Services NO leen este resolver ni auth(). El Controller lo consulta y entrega el
 * usuario al Service como argumento explícito (`$service->create($data, $currentUser->teacherId())`).
 * Así una prueba decide quién actúa pasando un id, sin depender de la sesión. Los Form Requests y
 * las Policies, que son capa HTTP, también pueden usarlo para autorizar.
 *
 * Los seeders y comandos no tienen sesión: usan App\Support\SystemActor, nunca este resolver.
 *
 * Las pruebas deciden quién actúa con Sanctum::actingAs (ver TestCase::actAsUserId()).
 */
class CurrentUser
{
    /** Id de la cuenta autenticada; null si no hay sesión. */
    public function id(): ?string
    {
        $id = auth()->id();

        return $id === null ? null : (string) $id;
    }

    /**
     * Id de la cuenta que actúa como docente en Academic y Exams; '' si no hay sesión.
     *
     * Es la misma cuenta que id(): que sea Docente lo comprueba cada Form Request con
     * UserRoleService::isTeacher(), no este resolver.
     */
    public function teacherId(): string
    {
        return (string) $this->id();
    }
}
