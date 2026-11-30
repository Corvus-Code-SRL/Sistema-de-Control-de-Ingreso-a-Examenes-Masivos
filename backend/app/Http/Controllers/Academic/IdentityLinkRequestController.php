<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\IdentityLinkRequestRequest;
use App\Http\Resources\Academic\GroupOptionResource;
use App\Services\Academic\IdentityLinkRequestService;
use App\Support\ApiResponse;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;

/**
 * HU-070 · Solicitar registro previo. Ninguna respuesta lleva CI, fotos, tokens ni enlaces.
 */
class IdentityLinkRequestController extends Controller
{
    private IdentityLinkRequestService $requests;

    private CurrentUser $currentUser;

    public function __construct(IdentityLinkRequestService $requests, CurrentUser $currentUser)
    {
        $this->requests = $requests;
        $this->currentUser = $currentUser;
    }

    public function groups(IdentityLinkRequestRequest $request): JsonResponse
    {
        return ApiResponse::success(GroupOptionResource::collection($this->requests->groups($this->currentUser->teacherId())));
    }

    public function show(IdentityLinkRequestRequest $request): JsonResponse
    {
        return ApiResponse::success($this->requests->summary($request->groupId(), $this->currentUser->teacherId()));
    }

    public function store(IdentityLinkRequestRequest $request): JsonResponse
    {
        $result = $this->requests->request($request->groupId(), $this->currentUser->teacherId());
        $queued = $result['encolados'] + $result['reintentos'];

        return ApiResponse::created($result, $queued === 1 ? '1 enlace en cola.' : "{$queued} enlaces en cola.");
    }
}
