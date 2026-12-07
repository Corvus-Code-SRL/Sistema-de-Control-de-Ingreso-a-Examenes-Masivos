<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Http\Requests\Security\IndexUserRequest;
use App\Http\Requests\Security\ShowUserRequest;
use App\Http\Resources\Security\UserDetailResource;
use App\Http\Resources\Security\UserResource;
use App\Models\User;
use App\Services\Security\UserQueryService;
use App\Support\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Consulta de cuentas para el Administrador.
 *
 * Ambas respuestas incluyen el usuario actual en meta, para que la vista sepa
 * cuál es su propia cuenta sin depender de una sesión.
 */
class UserQueryController extends Controller
{
    private UserQueryService $users;

    private CurrentUser $currentUser;

    public function __construct(UserQueryService $users, CurrentUser $currentUser)
    {
        $this->users = $users;
        $this->currentUser = $currentUser;
    }

    /** GET /api/usuarios */
    public function index(IndexUserRequest $request): AnonymousResourceCollection
    {
        return UserResource::collection($this->users->paginate(
            $request->search(),
            $request->roleFilter(),
            $request->page(),
            $request->perPage(),
            $request->status()
        ))
            ->additional(['meta' => $this->users->meta($this->currentUser->id())]);
    }

    /** GET /api/usuarios/{user} */
    public function show(ShowUserRequest $request, User $user): UserDetailResource
    {
        return (new UserDetailResource($this->users->findUser($user)))
            ->additional(['meta' => $this->users->meta($this->currentUser->id())]);
    }
}
