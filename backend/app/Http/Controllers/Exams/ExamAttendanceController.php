<?php

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Http\Resources\Exams\ExamAttendanceExamResource;
use App\Services\Exams\ExamAttendanceQueryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExamAttendanceController extends Controller
{
    public function index(Request $request, ExamAttendanceQueryService $service): JsonResponse
    {
        return ApiResponse::success(ExamAttendanceExamResource::collection($service->listAvailable($request->user())));
    }
}
