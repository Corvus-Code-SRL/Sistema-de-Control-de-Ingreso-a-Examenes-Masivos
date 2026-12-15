<?php

use App\Http\Controllers\Academic\AssistantController;
use App\Http\Controllers\Academic\MyAssistantGroupsController;
use App\Http\Controllers\Academic\MyGroupsController;
use App\Http\Controllers\Academic\GroupController;
use App\Http\Controllers\Academic\GroupStudentController;
use App\Http\Controllers\Academic\IdentityLinkRequestController;
use App\Http\Controllers\Academic\PeriodController;
use App\Http\Controllers\Academic\StudentRosterController;
use App\Http\Controllers\Academic\SubjectController;
use App\Http\Controllers\Academic\SubjectGroupController;
use App\Http\Controllers\Academic\SubjectCareerAssignmentController;
use App\Http\Controllers\Academic\FacultyController;
use App\Http\Controllers\Academic\UnassignSubjectCareerController;
use Illuminate\Support\Facades\Route;

// Rutas del módulo: academic

Route::get('materias', [SubjectController::class, 'index']);

Route::get('materias/administracion', [SubjectController::class, 'adminIndex']);

Route::get('periodos', [PeriodController::class, 'index']);

Route::get('facultades', [FacultyController::class, 'index']);

Route::get(
    'carreras/{id_carrera}/materias/{id_materia}/grupos',
    [SubjectGroupController::class, 'index']
);

// HU-006: asignar una materia existente a una carrera en un período (id_periodo obligatorio).
Route::prefix('administracion')
    ->group(function () {
        Route::get(
            'carreras',
            [SubjectCareerAssignmentController::class, 'careers']
        );

        // {career} admite hasta 9 dígitos para que nunca exceda el rango de int4 de la base.
        Route::get(
            'carreras/{career}/materias-asignables',
            [SubjectCareerAssignmentController::class, 'assignableSubjects']
        )
            ->where('career', '[0-9]{1,9}');

        Route::post(
            'carreras/{career}/materias',
            [SubjectCareerAssignmentController::class, 'store']
        )
            ->where('career', '[0-9]{1,9}');

        // El filtro id_carrera es un query param: lo valida ListSubjectCareerAssignmentsRequest.
        Route::get(
            'asignaciones',
            [SubjectCareerAssignmentController::class, 'index']
        );
    });

Route::get('grupos/{id_grupo}', [GroupController::class, 'show']);
// HU-029: auxiliares de un grupo propio (pestaña Auxiliares del curso). El id se valida en el
// Request, igual que el detalle del grupo: uno inválido responde 422.
Route::get('grupos/{id_grupo}/auxiliares', [AssistantController::class, 'forGroup']);
// HU-020: estudiantes inscritos en un grupo propio, paginados y con búsqueda. {id_grupo} admite
// hasta 9 dígitos para que nunca exceda el rango de int4 de la base.
Route::get('grupos/{id_grupo}/estudiantes', [GroupStudentController::class, 'index'])
    ->where('id_grupo', '[0-9]{1,9}');

Route::post('grupos', [GroupController::class, 'store']);

Route::put('grupos/{id_grupo}', [GroupController::class, 'update']);

Route::post(
    'grupos/{id_grupo}/nomina/preview',
    [StudentRosterController::class, 'preview']
);

Route::post(
    'grupos/{id_grupo}/nomina/confirm',
    [StudentRosterController::class, 'confirm']
);

// HU-070: solicitar registro previo. El POST solo deja los enlaces en cola; los envía el planificador.
Route::get('registro-previo/grupos', [IdentityLinkRequestController::class, 'groups']);
Route::get('grupos/{id_grupo}/registro-identidad', [IdentityLinkRequestController::class, 'show'])
    ->where('id_grupo', '[0-9]{1,9}');
Route::post('grupos/{id_grupo}/registro-identidad/enlaces', [IdentityLinkRequestController::class, 'store'])
    ->where('id_grupo', '[0-9]{1,9}');

// HU-029: auxiliares del docente. Hasta 9 dígitos para evitar desbordar int4; usuarios con UUID.
Route::prefix('docente')->group(function () {
    Route::get('auxiliares', [AssistantController::class, 'index']);
    Route::get('auxiliares/buscar', [AssistantController::class, 'search']);

    Route::get(
        'examenes/{id_examen}/auxiliares/sugeridos',
        [AssistantController::class, 'suggestedForExam']
    )->where('id_examen', '[0-9]{1,9}');

    Route::get('grupos', [MyGroupsController::class, 'index']);

    Route::post('auxiliares/{id_usuario}/grupos', [AssistantController::class, 'addToGroups'])
        ->whereUuid('id_usuario');

    Route::post('grupos/{id_grupo}/auxiliares', [AssistantController::class, 'addToGroup'])
        ->where('id_grupo', '[0-9]{1,9}');
    Route::post('examenes/{id_examen}/auxiliares', [AssistantController::class, 'enableForExam'])
        ->where('id_examen', '[0-9]{1,9}');

    Route::delete('grupos/{id_grupo}/auxiliares/{id_usuario}', [AssistantController::class, 'removeFromGroup'])
        ->where('id_grupo', '[0-9]{1,9}')
        ->whereUuid('id_usuario');
    Route::delete('examenes/{id_examen}/auxiliares/{id_usuario}', [AssistantController::class, 'removeFromExam'])
        ->where('id_examen', '[0-9]{1,9}')
        ->whereUuid('id_usuario');
});

// «Mis grupos» de solo lectura del Auxiliar: los grupos a los que está incorporado en el período vigente.
// El detalle y la nómina del grupo usan GET grupos/{id_grupo} y GET grupos/{id_grupo}/estudiantes.
Route::get('auxiliar/grupos', [MyAssistantGroupsController::class, 'index']);

// HU-008: desvincular una materia de una carrera en el período vigente.
// GET lista ofertas del período con conteo de grupos; POST cambia estado a INACTIVO.
Route::get('catalogo/desvincular-materia', [UnassignSubjectCareerController::class, 'index'])
    ->where(['carrera' => '[0-9]{1,9}', 'periodo' => '[0-9]{1,9}']);
Route::post('catalogo/desvincular-materia', [UnassignSubjectCareerController::class, 'unassign']);
Route::post('catalogo/reactivar-materia', [UnassignSubjectCareerController::class, 'reactivate']);
