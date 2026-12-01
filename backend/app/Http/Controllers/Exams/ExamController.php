<?php

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\CancelExamRequest;
use App\Http\Requests\Exams\CreateExamRequest;
use App\Http\Requests\Exams\ExtendExamScheduleRequest;
use App\Http\Requests\Exams\FinishExamRequest;
use App\Http\Requests\Exams\IndexExamRequest;
use App\Http\Requests\Exams\UpdateExamRequest;
use App\Http\Resources\Exams\ClassroomResource;
use App\Http\Resources\Exams\ExamResource;
use App\Http\Resources\Exams\GroupResource;
use App\Http\Resources\Exams\SubjectResource;
use App\Models\Exam;
use App\Services\Exams\ExamScheduleExtensionService;
use App\Services\Exams\ExamService;
use App\Services\Exams\ExamLifecycleService;
use App\Support\ApiResponse;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;

/**
 * Creación, modificación y cancelación de exámenes (HU-24).
 */
class ExamController extends Controller
{
    private ExamService $examService;

    private CurrentUser $currentUser;

    public function __construct(ExamService $examService, CurrentUser $currentUser)
    {
        $this->examService = $examService;
        $this->currentUser = $currentUser;
    }

    /** GET /api/examenes/formulario */
    public function formOptions(): JsonResponse
    {
        $options = $this->examService->formOptions($this->currentUser->teacherId());

        return ApiResponse::success([
            'materias'  => SubjectResource::collection($options['pairs']),
            'ambientes' => ClassroomResource::collection($options['classrooms']),
            'grupos'    => GroupResource::collection($options['groups']),
        ]);
    }

    /**
     * GET /api/examenes — los exámenes del docente actual. Con `?vista=programados` (vista
     * Programados) solo los vigentes: PROGRAMADO del período activo.
     */
    public function index(IndexExamRequest $request): JsonResponse
    {
        $exams = $request->wantsScheduledOnly()
            ? $this->examService->listScheduledForTeacher(
                $this->currentUser->teacherId(),
                [Exam::PROGRAMADO],
                true
            )
            : $this->examService->listForTeacher($this->currentUser->teacherId(), true);

        return ApiResponse::success(ExamResource::collection($exams));
    }

    /** GET /api/examenes/{exam} — solo lectura para un colaborador; editar y cancelar siguen siendo del creador. */
    public function show(Exam $exam): JsonResponse
    {
        $exam = $this->examService->findReadable($exam, $this->currentUser->teacherId());

        return ApiResponse::success(new ExamResource($exam));
    }

    /** POST /api/examenes */
    public function store(CreateExamRequest $request): JsonResponse
    {
        $exam = $this->examService->create($request->validated(), $this->currentUser->teacherId());

        return ApiResponse::created(new ExamResource($exam), 'Examen creado en estado Programado.');
    }

    /** PUT /api/examenes/{exam} */
    public function update(UpdateExamRequest $request, Exam $exam): JsonResponse
    {
        $exam = $this->examService->update($exam, $request->validated(), $this->currentUser->teacherId());

        return ApiResponse::success(new ExamResource($exam), 'Examen actualizado correctamente.');
    }

    /** POST /api/examenes/{exam}/cancelar */
    public function cancel(CancelExamRequest $request, Exam $exam): JsonResponse
    {
        $exam = $this->examService->cancel($exam, $this->currentUser->teacherId());

        return ApiResponse::success(new ExamResource($exam), 'Examen cancelado correctamente.');
    }

    /** POST /api/examenes/{exam}/finalizar */
    public function finish(FinishExamRequest $request, Exam $exam, ExamLifecycleService $lifecycle): JsonResponse
    {
        $exam = $lifecycle->finishManually($exam, $this->currentUser->teacherId());

        return ApiResponse::success(new ExamResource($exam), 'Examen finalizado correctamente.');
    }

    public function extendSchedule(
        ExtendExamScheduleRequest $request,
        Exam $exam,
        ExamScheduleExtensionService $extensions
    ): JsonResponse {
        $data = $request->validated();
        $exam = $extensions->extend(
            $exam,
            $this->currentUser->teacherId(),
            (int) $data['minutos_adicionales']
        );

        return ApiResponse::success(new ExamResource($exam), 'Horario ampliado correctamente.');
    }
}
