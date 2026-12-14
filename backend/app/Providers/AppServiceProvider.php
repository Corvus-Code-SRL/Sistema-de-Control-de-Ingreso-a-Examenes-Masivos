<?php

namespace App\Providers;

use App\Models\AccessToken;
use App\Services\Academic\Importers\CsvStudentRosterReader;
use App\Services\Academic\Importers\XlsxStudentRosterReader;
use App\Services\Security\Contracts\SisGateway;
use App\Services\Security\FakeSisGateway;
use App\Support\Audit\AuditContext;
use App\Support\Database\SciemPostgresConnector;
use App\Support\Identity\CiKeyring;
use App\Support\Identity\FacePhoto;
use App\Support\Images\ImageCompressor;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        // El esquema único ya crea personal_access_tokens (con usuarios UUID): se omite la migración de Sanctum.
        Sanctum::ignoreMigrations();

        /*
         * Cuando alguien pida SisGateway por inyección de dependencias,
         * Laravel entrega la implementación configurada.
         */
        $this->app->bind(SisGateway::class, function () {
            return new FakeSisGateway();
        });

        // Sesión de la petición para la bitácora: una sola instancia por petición (la llena TrackAuditSession).
        $this->app->singleton(AuditContext::class);

        // RNF-14: conector propio de PostgreSQL (nombre de aplicación y límites de sesión).
        $this->app->bind('db.connector.pgsql', function ($app) {
            return new SciemPostgresConnector($app->runningInConsole());
        });

        // Los lectores de nómina no leen la configuración: reciben el tope por constructor.
        foreach ([CsvStudentRosterReader::class, XlsxStudentRosterReader::class] as $reader) {
            $this->app->when($reader)
                ->needs('$maxRows')
                ->give(function () {
                    return (int) config('sciem.nomina_max_filas');
                });
        }

        // Las claves del CI llegan por aquí: ninguna clase de Support/Identity lee la configuración.
        $this->app->bind(CiKeyring::class, function () {
            return new CiKeyring(
                (string) config('sciem.identidad.ci_hmac_clave'),
                (string) config('sciem.identidad.ci_cifrado_clave'),
                (string) config('app.key')
            );
        });

        $this->app->bind(ImageCompressor::class, function () {
            return new ImageCompressor(
                (int) config('sciem.imagenes.lado_max'),
                (int) config('sciem.imagenes.calidad')
            );
        });

        // HU-069: la foto del rostro recibe sus límites por constructor.
        $this->app->bind(FacePhoto::class, function () {
            return new FacePhoto(
                (int) config('sciem.registro_identidad.foto.min_ancho'),
                (int) config('sciem.registro_identidad.foto.min_alto'),
                (int) config('sciem.registro_identidad.foto.max_pixeles')
            );
        });
    }

    public function boot()
    {
        Sanctum::usePersonalAccessTokenModel(AccessToken::class);

        // Sin claves del CI el control de ingreso no puede comparar nada: se falla al arrancar, con un mensaje claro.
        if ($this->mustCheckCiKeys()) {
            $this->app->make(CiKeyring::class)->assertUsable();
        }
    }

    private function mustCheckCiKeys(): bool
    {
        if ($this->app->environment('testing')) {
            return false;
        }

        if (! $this->app->runningInConsole()) {
            return true;
        }

        $command = (string) ($_SERVER['argv'][1] ?? '');

        return ! in_array($command, (array) config('sciem.identidad.comandos_sin_claves'), true);
    }
}
