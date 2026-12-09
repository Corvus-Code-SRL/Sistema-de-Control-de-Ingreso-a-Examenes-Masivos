<?php

use App\Http\Controllers\Incidents\StudentBenefitController;
use Illuminate\Support\Facades\Route;

// HU-057: registrar estudiante con beneficio (solo exámenes En curso, con el mismo alcance que las incidencias).
Route::post('examenes/{examen}/estudiantes/{estudiante}/beneficios', [StudentBenefitController::class, 'store'])
    ->where(['examen' => '[0-9]{1,9}', 'estudiante' => '[0-9]{1,9}'])
    ->name('benefits.store');

Route::get('beneficios/examenes', [StudentBenefitController::class, 'exams'])
    ->name('benefits.exams');

// La pantalla consulta este contexto cada 5 s: va bajo el limitador `polling`, no bajo `api`.
Route::get('beneficios/examenes/{examen}/contexto', [StudentBenefitController::class, 'context'])
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:polling')
    ->where('examen', '[0-9]{1,9}')
    ->name('benefits.context');
