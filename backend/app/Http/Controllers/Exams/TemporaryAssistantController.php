<?php

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\ChangeTemporaryAssistantRequest;
use App\Http\Requests\Exams\ShowTemporaryAssistantsRequest;
use App\Http\Requests\Exams\StoreTemporaryAssistantRequest;
use App\Http\Resources\Exams\ClassroomResource;
use App\Http\Resources\Exams\GeneratedCredentialsResource;
use App\Http\Resources\Exams\TemporaryAssistantResource;
use App\Models\Exam;
use App\Services\Exams\TemporaryAssistantQueryService;
use App\Services\Exams\TemporaryAssistantService;
use App\Support\ApiResponse;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Auxiliares temporales de un examen (HU-067): el docente dueño los crea, consulta, regenera y desactiva. */
class TemporaryAssistantController extends Controller
{
    private TemporaryAssistantService $service;
    private TemporaryAssistantQueryService $queries;
    private CurrentUser $currentUser;

    public function __construct(
        TemporaryAssistantService $service,
        TemporaryAssistantQueryService $queries,
        CurrentUser $currentUser
    ) {
        $this->service = $service;
        $this->queries = $queries;
        $this->currentUser = $currentUser;
    }

    /** GET /api/examenes/{exam}/auxiliares-temporales */
    public function index(ShowTemporaryAssistantsRequest $request, Exam $exam): JsonResponse
    {
        $result = $this->queries->listForExam($exam, $this->currentUser->teacherId());

        return ApiResponse::success([
            'estado' => $result['estado'],
            'nombre_examen' => $result['nombre_examen'],
            'editable' => $result['editable'],
            'ambientes' => ClassroomResource::collection($result['ambientes']),
            'auxiliares' => TemporaryAssistantResource::collection($result['auxiliares']),
        ]);
    }

    /** POST /api/examenes/{exam}/auxiliares-temporales */
    public function store(StoreTemporaryAssistantRequest $request, Exam $exam): JsonResponse
    {
        $created = $this->service->create($exam, $request->validated(), $this->currentUser->teacherId());

        return $this->withoutCaching(ApiResponse::created(
            new GeneratedCredentialsResource($created),
            'Auxiliar temporal creado. Guarde su contraseña: no se volverá a mostrar.'
        ));
    }

    /** POST /api/examenes/{exam}/auxiliares-temporales/{user}/regenerar-contrasenia */
    public function regenerate(ChangeTemporaryAssistantRequest $request, Exam $exam, string $user): JsonResponse
    {
        $result = $this->service->regenerate($exam, $user, $this->currentUser->teacherId());

        return $this->withoutCaching(ApiResponse::success(
            new GeneratedCredentialsResource($result),
            'Contraseña regenerada. Guárdela: no se volverá a mostrar.'
        ));
    }

    /** POST /api/examenes/{exam}/auxiliares-temporales/{user}/desactivar */
    public function deactivate(ChangeTemporaryAssistantRequest $request, Exam $exam, string $user): JsonResponse
    {
        $this->service->deactivate($exam, $user, $this->currentUser->teacherId());

        return ApiResponse::success(null, 'Auxiliar temporal desactivado.');
    }

    /** La respuesta lleva una contraseña que se muestra una sola vez: ningún cache debe guardarla. */
    private function withoutCaching(JsonResponse $response): JsonResponse
    {
        return $response->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
        ]);
    }
}
