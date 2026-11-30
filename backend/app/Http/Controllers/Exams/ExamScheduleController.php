<?php

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\ListExamSchedulesRequest;
use App\Http\Resources\Exams\TeacherExamScheduleResource;
use App\Services\Exams\ExamScheduleQueryService;
use App\Support\ApiResponse;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Horarios oficiales de los exámenes del docente, sin la nómina ni los grupos. */
class ExamScheduleController extends Controller
{
    private ExamScheduleQueryService $schedules;

    private CurrentUser $currentUser;

    public function __construct(ExamScheduleQueryService $schedules, CurrentUser $currentUser)
    {
        $this->schedules = $schedules;
        $this->currentUser = $currentUser;
    }

    /** GET /api/examenes/horarios */
    public function index(ListExamSchedulesRequest $request): JsonResponse
    {
        $exams = $this->schedules->listForTeacher($this->currentUser->teacherId());

        return ApiResponse::success(TeacherExamScheduleResource::collection($exams));
    }
}
