<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Guarda la regla de docs/architecture/usuario-actual.md: los Services reciben al usuario
 * como argumento y nunca lo resuelven ellos mismos, para que las pruebas puedan decidir
 * quién actúa.
 */
class ServicesDoNotResolveCurrentUserTest extends TestCase
{
    private const FORBIDDEN = [
        'auth(' => 'auth()',
        'Auth::' => 'la fachada Auth',
        'CurrentUser' => 'el resolver CurrentUser',
        'SystemActor' => 'la cuenta de sistema SystemActor',
        'sciem.usuario_prueba' => 'config(sciem.usuario_prueba)',
        '->user()' => 'el usuario de la petición',
    ];

    /**
     * Las tareas programadas sin sesión pueden firmar con la cuenta de sistema. Lo mismo declara
     * SystemActorOnlyForSeedersTest.
     */
    private const SYSTEM_ACTOR_TASKS = [
        'app/Services/Security/TemporaryAssistantExpiryService.php',
        'app/Services/Academic/AcademicPeriodAutomationService.php',
    ];

    public function test_ningun_service_resuelve_el_usuario_actual(): void
    {
        $violations = [];

        foreach ($this->serviceFiles() as $file) {
            $code = file_get_contents($file);
            $relative = substr($file, strlen(dirname(__DIR__, 3)) + 1);

            foreach (self::FORBIDDEN as $needle => $label) {
                $isScheduledTask = in_array($relative, self::SYSTEM_ACTOR_TASKS, true)
                    && in_array($needle, ['SystemActor', 'sciem.usuario_prueba'], true);

                if (! $isScheduledTask && strpos($code, $needle) !== false) {
                    $violations[] = $relative . " usa {$label}";
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Los Services reciben el usuario por argumento desde el Controller:\n" . implode("\n", $violations)
        );
    }

    /** @return array<int, string> */
    private function serviceFiles(): array
    {
        $root = dirname(__DIR__, 3) . '/app/Services';
        $files = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
