<?php

namespace App\Http\Controllers\Incidents;

use App\Http\Controllers\Controller;
use App\Http\Requests\Incidents\BrowseStudentBenefitExamsRequest;
use App\Http\Requests\Incidents\StoreStudentBenefitRequest;
use App\Http\Requests\Incidents\StudentBenefitContextRequest;
use App\Http\Resources\Incidents\StudentBenefitContextResource;
use App\Http\Resources\Incidents\StudentBenefitResource;
use App\Http\Resources\Incidents\WorkspaceExamResource;
use App\Services\Incidents\StudentBenefitService;
use App\Services\Incidents\StudentBenefitWorkspaceService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class StudentBenefitController extends Controller
{
    public function store(StoreStudentBenefitRequest $request, StudentBenefitService $benefits): JsonResponse
    {
        $input = $request->validated();
        $benefit = $benefits->register((int) $input['examen'], (int) $input['estudiante'], $request->user());

        return ApiResponse::created(new StudentBenefitResource($benefit), 'Beneficio registrado');
    }

    public function exams(
        BrowseStudentBenefitExamsRequest $request,
        StudentBenefitWorkspaceService $workspace
    ): JsonResponse {
        $page = $workspace->exams($request->validated(), $request->user());

        return response()->json([
            'data' => WorkspaceExamResource::collection($page->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function context(
        StudentBenefitContextRequest $request,
        StudentBenefitWorkspaceService $workspace
    ): JsonResponse {
        $filters = $request->validated();
        $context = $workspace->context((int) $filters['examen'], $filters, $request->user());

        return ApiResponse::success(new StudentBenefitContextResource($context));
    }
}
