<?php

namespace Tests\Feature\Support;

use App\Support\Storage\IdentityPhotoStorage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IdentityPhotoStorageTest extends TestCase
{
    public function test_la_noche_del_31_de_diciembre_la_foto_va_en_la_carpeta_del_anio_de_la_paz(): void
    {
        Storage::fake(IdentityPhotoStorage::DISK);
        $this->travelTo(Carbon::parse('2026-12-31 20:30', 'America/La_Paz')->utc());

        $paths = (new IdentityPhotoStorage())->store(['foto' => 'foto', 'miniatura' => 'miniatura']);

        $this->assertStringStartsWith(IdentityPhotoStorage::DIRECTORY . '/2026/', $paths['foto_ruta']);
        $this->assertStringStartsWith(IdentityPhotoStorage::DIRECTORY . '/2026/', $paths['foto_miniatura_ruta']);
    }
}
