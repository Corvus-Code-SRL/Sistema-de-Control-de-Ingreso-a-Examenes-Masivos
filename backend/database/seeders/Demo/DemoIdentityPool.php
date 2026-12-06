<?php

namespace Database\Seeders\Demo;

/**
 * Genera datos personales ficticios y deterministas para el poblado demo: nombres bolivianos con tildes, códigos
 * SIS (año de ingreso + 5 dígitos correlativos), CI inventados de 7 u 8 dígitos, teléfonos +591 y correos de
 * example.test. Usa su propio generador (LCG de 31 bits) para que la misma semilla dé siempre la misma salida,
 * sin depender de mt_rand, que los Services podrían consumir.
 */
final class DemoIdentityPool
{
    private const WOMEN = [
        'María Fernanda', 'Ana Lucía', 'Gabriela', 'Daniela', 'Valeria', 'Camila', 'Andrea', 'Paola', 'Lizeth',
        'Mariela', 'Roxana', 'Wendy', 'Jhoselyn', 'Nayeli', 'Ximena', 'Carla', 'Patricia', 'Verónica', 'Rocío',
        'Sofía', 'Brenda', 'Mónica', 'Leydi', 'Noemí', 'Tatiana', 'Belén', 'Inés', 'Dayana',
    ];

    private const MEN = [
        'Juan Carlos', 'José Luis', 'Luis Fernando', 'Marcelo', 'Rodrigo', 'Álvaro', 'Iván', 'Jhonny', 'Wilson',
        'Edson', 'Mauricio', 'Diego', 'Sergio', 'Grover', 'René', 'Fabricio', 'Joel', 'Rubén', 'Néstor', 'Óscar',
        'Gonzalo', 'Limbert', 'Adrián', 'Cristian', 'Henry', 'Jesús', 'Martín', 'Raúl',
    ];

    private const SURNAMES = [
        'Mamani', 'Quispe', 'Condori', 'Choque', 'Huanca', 'Flores', 'Vargas', 'Rojas', 'Mendoza', 'Aliaga',
        'Gutiérrez', 'Céspedes', 'Terrazas', 'Sánchez', 'Fernández', 'Villarroel', 'Torrico', 'Arnez', 'Orellana',
        'Camacho', 'Zurita', 'Montaño', 'Siles', 'Rocha', 'Coca', 'Ayala', 'Soliz', 'Herbas', 'Guzmán', 'Claros',
        'Antezana', 'Galarza', 'Ugarte', 'Peredo', 'Vallejos', 'Medrano', 'Laime', 'Colque', 'Copa', 'Apaza',
        'Mercado', 'Salazar', 'Pérez', 'Ríos', 'Ledezma', 'Escóbar', 'Andia', 'Veizaga',
    ];

    private int $state;

    /** @var array<string, true> */
    private array $usedCi = [];

    /** @var array<int, int> último correlativo por año de ingreso */
    private array $sisCounters = [];

    /** @var array<string, int> */
    private array $usedEmails = [];

    public function __construct(int $seed)
    {
        $this->state = abs($seed) % 2147483647 ?: 1;
    }

    /** Entero uniforme en [min, max]. */
    public function int(int $min, int $max): int
    {
        $this->state = ($this->state * 48271) % 2147483647;

        return $min + ($this->state % ($max - $min + 1));
    }

    /**
     * @template T
     * @param array<int, T> $items
     * @return T
     */
    public function pick(array $items)
    {
        return $items[$this->int(0, count($items) - 1)];
    }

    public function chance(int $percent): bool
    {
        return $this->int(1, 100) <= $percent;
    }

    /** @return array{nombre: string, apellido_paterno: string, apellido_materno: string} */
    public function person(): array
    {
        $paternal = $this->pick(self::SURNAMES);

        do {
            $maternal = $this->pick(self::SURNAMES);
        } while ($maternal === $paternal);

        return [
            'nombre' => $this->pick($this->chance(50) ? self::WOMEN : self::MEN),
            'apellido_paterno' => $paternal,
            'apellido_materno' => $maternal,
        ];
    }

    /** Código SIS de 9 dígitos: año de ingreso + 5 dígitos correlativos (202300142). */
    public function studentSis(int $year): string
    {
        $next = ($this->sisCounters[$year] ?? $this->int(80, 400)) + $this->int(1, 6);
        $this->sisCounters[$year] = $next;

        return sprintf('%d%05d', $year, $next);
    }

    /** CI inventado de 7 u 8 dígitos, único dentro del poblado y sin cero inicial. */
    public function ci(): string
    {
        do {
            $ci = $this->chance(70)
                ? (string) $this->int(3000000, 9999999)
                : (string) $this->int(10000000, 15999999);
        } while (isset($this->usedCi[$ci]));

        $this->usedCi[$ci] = true;

        return $ci;
    }

    /** Teléfono boliviano ficticio: +591 y 8 dígitos que empiezan con 6 o 7. */
    public function phone(): string
    {
        return sprintf('+591 %d%07d', $this->chance(70) ? 7 : 6, $this->int(0, 9999999));
    }

    public function email(array $person): string
    {
        $base = $this->slug(strtok($person['nombre'], ' ') . '.' . $person['apellido_paterno']);
        $count = $this->usedEmails[$base] = ($this->usedEmails[$base] ?? 0) + 1;

        return ($count === 1 ? $base : $base . $count) . '@example.test';
    }

    private function slug(string $text): string
    {
        $plain = strtr($text, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n',
        ]);

        return strtolower(preg_replace('/[^A-Za-z.]/', '', $plain));
    }
}
