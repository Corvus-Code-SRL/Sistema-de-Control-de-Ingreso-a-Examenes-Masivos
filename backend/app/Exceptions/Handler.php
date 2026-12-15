<?php

namespace App\Exceptions;

use App\Exceptions\Academic\GroupNotEditableException;
use App\Exceptions\Academic\IdentityLinkException;
use App\Exceptions\Academic\IdentityLinkRequestException;
use App\Exceptions\Academic\StudentRosterFileException;
use App\Exceptions\Academic\StudentRosterGroupAccessException;
use App\Exceptions\Academic\StudentRosterPreviewUnavailableException;
use App\Exceptions\EntryControl\EntryOpeningException;
use App\Exceptions\EntryControl\LateEntryException;
use App\Exceptions\Exams\CollaboratorInvitationOwnershipException;
use App\Exceptions\Exams\DuplicateInvitationException;
use App\Exceptions\Exams\ExamAssistantNotFoundException;
use App\Exceptions\Exams\ExamOwnershipException;
use App\Exceptions\Exams\ExamStateException;
use App\Exceptions\Exams\ExamTimerAdjustmentException;
use App\Exceptions\Exams\ExamTimerLimitException;
use App\Exceptions\Exams\ExamWarningsException;
use App\Exceptions\Exams\FinalReportUnavailableException;
use App\Exceptions\Exams\StaleDistributionException;
use App\Exceptions\Exams\TemporaryAssistantEndedException;
use App\Exceptions\Exams\TemporaryAssistantExamStateException;
use App\Exceptions\Exams\TemporaryAssistantNotFoundException;
use App\Exceptions\Exams\TemporaryAssistantOwnershipException;
use App\Exceptions\Security\AccountStatusException;
use App\Exceptions\Security\DuplicateAccountException;
use App\Exceptions\Security\InactiveAccountException;
use App\Exceptions\Security\InvalidCredentialsException;
use App\Exceptions\Security\PasswordResetException;
use App\Exceptions\Security\NoCurrentRoleException;
use App\Exceptions\Security\PasswordChangeRequiredException;
use App\Exceptions\Security\SelfRoleAssignmentException;
use App\Exceptions\Security\GuestCodeTakenException;
use App\Exceptions\Security\GuestCodesExhaustedException;
use App\Exceptions\Security\RoleNotAllowedForAccountException;
use App\Exceptions\Security\SystemAccountProtectedException;
use App\Exceptions\Security\TemporaryAccountEndedException;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use App\Support\Uploads\PhotoLimit;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use App\Exceptions\Incidents\IncidentAlreadyReviewedException;
use App\Exceptions\Incidents\IncidentOwnershipException;
use App\Exceptions\Incidents\IncidentReportNotFoundException;
use App\Exceptions\RiskCenter\ApprovingTeacherStateException;
use App\Exceptions\RiskCenter\RectificationRequestClosedException;
use App\Exceptions\RiskCenter\RectificationRequestOwnershipException;
use App\Exceptions\RiskCenter\RectificationRequestPendingException;
use App\Exceptions\RiskCenter\RiskRecordAlreadyRectifiedException;
use Throwable;

class Handler extends ExceptionHandler
{
    /** SQLSTATE de consulta cancelada por tiempo (57014) y de lock no disponible (55P03). */
    public const BUSY_SQLSTATES = ['57014', '55P03'];

    public const BUSY_MESSAGE = 'El sistema está ocupado en este momento. Intente de nuevo en unos segundos.';

    /**
     * Excepciones de negocio: son resultados esperados que ya responden con su propio render(), no
     * fallos. Reportarlas llena el log de trazas (algunas con nombres de personas) y tapa los
     * errores reales. QueryException, TypeError y demás siguen reportándose.
     *
     * Quedan reportadas a propósito ActivePeriodNotConfiguredException (error de despliegue) y
     * SisNoDisponibleException (el SIS caído es una señal operativa). Toda clase de app/Exceptions
     * debe figurar aquí o en ErrorReportingTest::REPORTED.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        GroupNotEditableException::class,
        IdentityLinkRequestException::class,
        IdentityLinkException::class,
        StudentRosterFileException::class,
        StudentRosterGroupAccessException::class,
        StudentRosterPreviewUnavailableException::class,
        EntryOpeningException::class,
        LateEntryException::class,
        CollaboratorInvitationOwnershipException::class,
        DuplicateInvitationException::class,
        ExamAssistantNotFoundException::class,
        ExamOwnershipException::class,
        ExamStateException::class,
        \App\Exceptions\EntryControl\EntryRoomWarningException::class,
        ExamTimerAdjustmentException::class,
        ExamTimerLimitException::class,
        ExamWarningsException::class,
        FinalReportUnavailableException::class,
        StaleDistributionException::class,
        AccountStatusException::class,
        DuplicateAccountException::class,
        InactiveAccountException::class,
        InvalidCredentialsException::class,
        PasswordResetException::class,
        NoCurrentRoleException::class,
        PasswordChangeRequiredException::class,
        SelfRoleAssignmentException::class,
        GuestCodeTakenException::class,
        GuestCodesExhaustedException::class,
        RoleNotAllowedForAccountException::class,
        SystemAccountProtectedException::class,
        TemporaryAccountEndedException::class,
        TemporaryAssistantEndedException::class,
        TemporaryAssistantExamStateException::class,
        TemporaryAssistantNotFoundException::class,
        TemporaryAssistantOwnershipException::class,
        IncidentAlreadyReviewedException::class,
        IncidentOwnershipException::class,
        IncidentReportNotFoundException::class,
        RiskRecordAlreadyRectifiedException::class,
        ApprovingTeacherStateException::class,
        RectificationRequestClosedException::class,
        RectificationRequestOwnershipException::class,
        RectificationRequestPendingException::class,
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        'contrasenia_temporal',
        'contrasenia_actual',
        'contrasenia_nueva',
        'contrasenia_nueva_confirmation',
    ];

    /**
     * La API no tiene pantalla de login que redirigir (la sirve la SPA): sin sesión siempre
     * responde 401 en JSON, aunque el cliente no mande `Accept: application/json`. El
     * comportamiento por defecto redirige a route('login'), que no existe, y termina en un 500.
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        return response()->json(['message' => $exception->getMessage()], 401);
    }

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // RNF-14: la base cortó la consulta por statement_timeout (57014) o dejó de esperar un lock por
        // lock_timeout (55P03). Es saturación pasajera, no un error del usuario: 503 con un mensaje
        // para reintentar. La excepción se sigue reportando (señal operativa).
        $this->renderable(function (QueryException $e, Request $request) {
            if (in_array((string) $e->getCode(), self::BUSY_SQLSTATES, true)) {
                return ApiResponse::error(self::BUSY_MESSAGE, 503);
            }
        });

        // El cuerpo superó post_max_size (30 MB): PHP lo descarta y Laravel responde sin mensaje.
        $this->renderable(function (PostTooLargeException $e, Request $request) {
            if ($request->is('api/grupos/*/nomina/*')) {
                return ApiResponse::error('La nómina no puede superar los 10 MB.', 413);
            }

            if ($request->is(
                'api/control-ingreso/examenes/*/intentos/*/reporte',
                'api/control-ingreso/examenes/*/retrasos/intentos/*/reporte',
                'api/examenes/*/estudiantes/*/incidencias'
            )) {
                return ApiResponse::error(sprintf(
                    'Los archivos pesan demasiado. Adjunte hasta %d de %s cada uno.',
                    config('sciem.uploads.max_report_files'),
                    PhotoLimit::label()
                ), 413);
            }
        });
    }
}
