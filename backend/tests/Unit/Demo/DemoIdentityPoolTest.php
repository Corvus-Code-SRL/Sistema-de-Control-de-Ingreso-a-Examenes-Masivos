<?php

namespace Tests\Unit\Demo;

use Database\Seeders\Demo\DemoIdentityPool;
use PHPUnit\Framework\TestCase;

/**
 * Generadores del poblado demo: formatos de SIS, CI, teléfono y correo, unicidad y determinismo por semilla.
 */
class DemoIdentityPoolTest extends TestCase
{
    public function test_same_seed_gives_same_people_and_codes(): void
    {
        $this->assertSame($this->sample(2026), $this->sample(2026));
        $this->assertNotSame($this->sample(2026), $this->sample(7));
    }

    public function test_sis_is_admission_year_plus_five_increasing_digits(): void
    {
        $pool = new DemoIdentityPool(2026);
        $previous = 0;

        for ($i = 0; $i < 200; $i++) {
            $sis = $pool->studentSis(2023);
            $this->assertMatchesRegularExpression('/^2023\d{5}$/', $sis);
            $this->assertGreaterThan($previous, (int) $sis);
            $previous = (int) $sis;
        }
    }

    public function test_ci_has_seven_or_eight_digits_and_never_repeats(): void
    {
        $pool = new DemoIdentityPool(2026);
        $seen = [];

        for ($i = 0; $i < 2000; $i++) {
            $ci = $pool->ci();
            $this->assertMatchesRegularExpression('/^[1-9]\d{6,7}$/', $ci);
            $this->assertArrayNotHasKey($ci, $seen);
            $seen[$ci] = true;
        }
    }

    public function test_phone_is_bolivian_mobile(): void
    {
        $pool = new DemoIdentityPool(2026);

        for ($i = 0; $i < 200; $i++) {
            $this->assertMatchesRegularExpression('/^\+591 [67]\d{7}$/', $pool->phone());
        }
    }

    public function test_email_is_unique_and_only_in_example_test(): void
    {
        $pool = new DemoIdentityPool(2026);
        $person = ['nombre' => 'José Luis', 'apellido_paterno' => 'Céspedes', 'apellido_materno' => 'Ñuflo'];

        $this->assertSame('jose.cespedes@example.test', $pool->email($person));
        $this->assertSame('jose.cespedes2@example.test', $pool->email($person));

        for ($i = 0; $i < 200; $i++) {
            $this->assertMatchesRegularExpression('/^[a-z.]+\d*@example\.test$/', $pool->email($pool->person()));
        }
    }

    public function test_person_has_two_different_surnames(): void
    {
        $pool = new DemoIdentityPool(2026);

        for ($i = 0; $i < 200; $i++) {
            $person = $pool->person();
            $this->assertNotSame($person['apellido_paterno'], $person['apellido_materno']);
            $this->assertNotSame('', $person['nombre']);
        }
    }

    /** @return array<int, mixed> */
    private function sample(int $seed): array
    {
        $pool = new DemoIdentityPool($seed);

        return [$pool->person(), $pool->person(), $pool->studentSis(2024), $pool->ci(), $pool->phone()];
    }
}
