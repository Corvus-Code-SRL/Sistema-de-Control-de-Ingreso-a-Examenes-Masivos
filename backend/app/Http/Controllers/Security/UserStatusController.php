<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Http\Requests\Security\UserStatusRequest;
use App\Http\Resources\Security\UserResource;
use App\Models\User;
use App\Services\Security\AccountStatusService;
use App\Support\ApiResponse;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Habilitar y deshabilitar cuentas. */
class UserStatusController extends Controller
{
    private AccountStatusService $status;

    private CurrentUser $currentUser;

    public function __construct(AccountStatusService $status, CurrentUser $currentUser)
    {
        $this->status = $status;
        $this->currentUser = $currentUser;
    }

    /** POST /api/usuarios/{user}/deshabilitar */
    public function disable(UserStatusRequest $request, User $user): JsonResponse
    {
        $account = $this->status->disable($user, $this->currentUser->id());

        return ApiResponse::success(new UserResource($account), 'Cuenta deshabilitada correctamente.');
    }

    /** POST /api/usuarios/{user}/habilitar */
    public function enable(UserStatusRequest $request, User $user): JsonResponse
    {
        $account = $this->status->enable($user, $this->currentUser->id());

        return ApiResponse::success(new UserResource($account), 'Cuenta habilitada correctamente.');
    }
}
