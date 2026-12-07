<?php

use App\Http\Controllers\Reports\Academic\IncidentsReportController;
use App\Http\Controllers\Reports\Security\AuditLogReportController;
use Illuminate\Support\Facades\Route;

// Rutas del módulo: reports

Route::prefix('reportes')->group(function () {
    // HU-068
    Route::get('bitacora', [AuditLogReportController::class, 'index'])
        ->name('reportes.bitacora');

    Route::get('bitacora/pdf', [AuditLogReportController::class, 'pdf'])
        ->name('reportes.bitacora.pdf');

    Route::get('bitacora/excel', [AuditLogReportController::class, 'excel'])
        ->name('reportes.bitacora.excel');

    // HU-063: incidencias por tipo (reemplaza al reporte de intentos a exámenes ajenos).
    Route::get('incidencias', [IncidentsReportController::class, 'index'])
        ->name('reportes.incidencias');

    Route::get('incidencias/pdf', [IncidentsReportController::class, 'pdf'])
        ->name('reportes.incidencias.pdf');

    Route::get('incidencias/excel', [IncidentsReportController::class, 'excel'])
        ->name('reportes.incidencias.excel');
});
