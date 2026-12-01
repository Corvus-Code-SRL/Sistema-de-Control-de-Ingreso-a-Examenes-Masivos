<?php

declare(strict_types=1);

// Utilidad del despliegue: dice si la base ya tiene datos de SCIEM, para decidir si hay algo que respaldar.
// Imprime una sola palabra y termina con código 0:
//   inicializada     existe la tabla de migraciones: hay una instalación previa y se respalda.
//   vacia            la base no tiene ninguna tabla: primera instalación, no hay nada que respaldar.
//   sin-migraciones  hay tablas pero no la de migraciones: base desconocida, se respalda por seguridad.
// Cualquier error (por ejemplo, sin conexión a la base) termina con código 1 y NO se interpreta como
// base vacía: así una falla de red nunca hace que se omita el respaldo.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Esta utilidad solo se ejecuta por línea de comandos.\n");
    exit(1);
}

$basePath = '/var/www/sciem/backend';
require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $connection = DB::connection();
    $schema = (string) config('database.connections.'.$connection->getName().'.schema', 'public');
    $table = (string) config('database.migrations', 'migrations');

    $tables = $connection->select(
        'SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = ?',
        [$schema, 'BASE TABLE']
    );
    $names = array_map(static fn (object $row): string => (string) $row->table_name, $tables);
} catch (Throwable $exception) {
    // Solo la clase: el mensaje de una conexión fallida podría incluir datos del entorno.
    fwrite(STDERR, 'No se pudo consultar el estado de la base ('.get_class($exception).").\n");
    exit(1);
}

if (in_array($table, $names, true)) {
    echo "inicializada\n";
} elseif ($names === []) {
    echo "vacia\n";
} else {
    echo "sin-migraciones\n";
}
