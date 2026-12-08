<?php

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\ShowExamAttendanceRequest;
use App\Http\Resources\Exams\ExamAttendanceDetailResource;
use App\Http\Resources\Exams\ExamAttendanceExamResource;
use App\Services\Exams\ExamAttendanceQueryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Expone el seguimiento de ingreso y sus resúmenes para los actores autorizados del examen.
 */
class ExamAttendanceController extends Controller
{
    public function index(Request $request, ExamAttendanceQueryService $service): JsonResponse
    {
        return ApiResponse::success(ExamAttendanceExamResource::collection($service->listAvailable($request->user())));
    }

    public function summary(Request $request, int $exam, ExamAttendanceQueryService $service): JsonResponse
    {
        return ApiResponse::success($service->summary($request->user(), $exam));
    }

    public function show(
        ShowExamAttendanceRequest $request,
        int $exam,
        ExamAttendanceQueryService $service
    ): ExamAttendanceDetailResource {
        return new ExamAttendanceDetailResource($service->detail($request->user(), $exam, $request->validated()));
    }
}
