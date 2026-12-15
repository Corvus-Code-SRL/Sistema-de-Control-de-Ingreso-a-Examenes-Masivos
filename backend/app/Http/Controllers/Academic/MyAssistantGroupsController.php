<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\ListAssistantGroupsRequest;
use App\Http\Resources\Academic\AssistantGroupResource;
use App\Services\Academic\AssistantGroupService;
use App\Support\ApiResponse;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;

/**
 * Grupos a los que está incorporado el Auxiliar, en el período vigente (solo lectura).
 */
class MyAssistantGroupsController extends Controller
{
    private AssistantGroupService $assistantGroups;

    private CurrentUser $currentUser;

    public function __construct(AssistantGroupService $assistantGroups, CurrentUser $currentUser)
    {
        $this->assistantGroups = $assistantGroups;
        $this->currentUser = $currentUser;
    }

    public function index(ListAssistantGroupsRequest $request): JsonResponse
    {
        $items = $this->assistantGroups->listForAssistant((string) $this->currentUser->id());

        return ApiResponse::success(AssistantGroupResource::collection(collect($items)));
    }
}
