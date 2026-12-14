<?php

namespace Tests\Feature\Students;

use App\Models\IdentityLink;
use App\Models\Period;
use App\Support\Identity\CiCipher;
use App\Support\Identity\CiFingerprint;
use App\Support\Identity\CiNumber;
use App\Support\Identity\IdentityToken;
use App\Support\Storage\IdentityPhotoStorage;
use Database\Seeders\ActionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsAcademicCatalog;
use Tests\Concerns\SeedsIdentityLinks;
use Tests\Concerns\MakesTestPhotos;
use Tests\TestCase;

/**
 * HU-069 · Registrar identidad estudiantil: el estudiante, sin cuenta, abre su enlace personal (HU-070) y
 * registra su CI y la foto de su rostro para el período del grupo.
 */
class IdentityRegistrationTest extends TestCase
{
    use DatabaseTransactions;
    use MakesTestPhotos;
    use SeedsAcademicCatalog;
    use SeedsIdentityLinks;

    private int $studentId;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(IdentityPhotoStorage::DISK);
        $this->seed(ActionSeeder::class);
        $this->seedAcademicCatalog();
        $this->studentId = $this->createStudentInGroup($this->grupoPropioId, '202210443');
        $this->actAsGuest();
    }

    protected function tearDown(): void
    {
        RateLimiter::clear('identity');
        parent::tearDown();
    }

    private function sentLink(?string $expiresAt = null, ?int $groupId = null): array
    {
        return $this->createIdentityLink(
            $this->studentId,
            $groupId ?? $this->grupoPropioId,
            $this->docenteId,
            IdentityLink::SENT,
            $expiresAt
        );
    }

    private function open(string $token): TestResponse
    {
        return $this->postJson('/api/registro-identidad/consultar', ['token' => $token]);
    }

    private function submit(string $token, array $overrides = []): TestResponse
    {
        return $this->post('/api/registro-identidad', array_merge([
            'token' => $token,
            'confirmacion' => '1',
            'ci_numero' => '7894561',
            'ci_complemento' => '1b',
            'foto' => UploadedFile::fake()->image('foto.jpg', 600, 800),
        ], $overrides), ['Accept' => 'application/json']);
    }

    private function identity(?int $periodId = null): ?object
    {
        return DB::table('identidad_estudiante')
            ->where('id_estudiante', $this->studentId)
            ->where('id_gestion_periodo', $periodId ?? $this->periodoActivoId)
            ->first();
    }

    private function linkState(int $id): string
    {
        return (string) DB::table('enlace_registro_identidad')->where('id_enlace', $id)->value('estado');
    }

    // CA-1: abrir el enlace muestra los datos precargados y no lo gasta.
    public function test_abrir_un_enlace_vigente_muestra_nombre_sis_y_periodo_sin_gastarlo(): void
    {
        $link = $this->sentLink();

        $this->open($link['token'])->assertOk()
            ->assertJsonPath('data.estado', 'VIGENTE')
            ->assertJsonPath('data.estudiante.nombre_completo', 'Camila Álvarez Rojas')
            ->assertJsonPath('data.estudiante.cod_sis', '202210443')
            ->assertJsonPath('data.periodo', Period::query()->withLabel()->find($this->periodoActivoId)->label);

        $this->assertSame(IdentityLink::SENT, $this->linkState($link['id']));
    }

    public function test_las_respuestas_no_se_guardan_ni_envian_el_referer(): void
    {
        $response = $this->open($this->sentLink()['token']);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    // CA-2
    public function test_un_token_inexistente_o_mal_formado_responde_404_sin_datos(): void
    {
        $this->open(IdentityToken::generate()['token'])->assertNotFound()
            ->assertExactJson(['message' => 'El enlace no es válido.', 'estado' => 'NO_ENCONTRADO']);
        $this->open('abc')->assertNotFound();
        $this->postJson('/api/registro-identidad/consultar', [])->assertStatus(422);
    }

    public function test_un_enlace_en_cola_no_se_puede_abrir(): void
    {
        $id = $this->createIdentityLink($this->studentId, $this->grupoPropioId, $this->docenteId, IdentityLink::PENDING)['id'];
        $token = IdentityToken::generate();
        DB::table('enlace_registro_identidad')->where('id_enlace', $id)->update(['token_hash' => $token['hash']]);

        $this->open($token['token'])->assertNotFound();
    }

    // CA-3
    public function test_un_enlace_vencido_no_muestra_datos_ni_guarda(): void
    {
        $link = $this->sentLink(now()->subMinute()->toDateTimeString());

        $this->open($link['token'])->assertOk()->assertExactJson(['data' => ['estado' => 'VENCIDO']]);
        $this->submit($link['token'])->assertStatus(410)->assertJsonPath('estado', 'VENCIDO');
        $this->assertNull($this->identity());
    }

    public function test_un_enlace_revocado_con_error_o_en_revision_se_trata_como_vencido(): void
    {
        foreach ([IdentityLink::REVOKED, IdentityLink::SEND_ERROR, IdentityLink::NEEDS_REVIEW] as $state) {
            DB::table('enlace_registro_identidad')->delete();
            $link = $this->createIdentityLink($this->studentId, $this->grupoPropioId, $this->docenteId, $state);

            $this->open($link['token'])->assertOk()->assertExactJson(['data' => ['estado' => 'VENCIDO']]);
        }
    }

    // CA-10: registro correcto (cifrado + HMAC, foto privada) y enlace usado.
    public function test_registra_el_ci_cifrado_con_huella_y_la_foto_del_periodo_y_gasta_el_enlace(): void
    {
        $link = $this->sentLink();

        $this->submit($link['token'])->assertCreated()
            ->assertExactJson(['data' => ['estado' => 'REGISTRADO'], 'mensaje' => 'Registro recibido.']);

        $identity = $this->identity();
        $this->assertNotNull($identity);
        $this->assertSame($link['id'], (int) $identity->id_enlace);
        $this->assertStringNotContainsString('7894561', $identity->ci_cifrado);
        $this->assertSame('7894561-1B', app(CiCipher::class)->decrypt($identity->ci_cifrado));
        $this->assertSame(app(CiFingerprint::class)->of(CiNumber::fromParts('7894561', '1B')), $identity->ci_hmac);
        $this->assertNull(
            DB::table('estudiante')->where('id_estudiante', $this->studentId)->value('ci_hmac'),
            'El registro por enlace no toca estudiante.ci_hmac.'
        );

        Storage::disk('local')->assertExists([$identity->foto_ruta, $identity->foto_miniatura_ruta]);
        $this->assertStringStartsWith('identidad/fotos/', $identity->foto_ruta);
        $this->assertStringNotContainsString('202210443', $identity->foto_ruta);

        $this->assertSame(IdentityLink::USED, $this->linkState($link['id']));
    }

    public function test_la_foto_guardada_es_un_jpeg_nuevo_de_800_por_1000_y_miniatura_sin_exif(): void
    {
        $this->submit($this->sentLink()['token'], ['foto' => UploadedFile::fake()->image('rostro.png', 900, 900)])->assertCreated();

        $identity = $this->identity();
        $photo = Storage::disk('local')->get($identity->foto_ruta);

        $this->assertSame([800, 1000, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($photo), 0, 3));
        $this->assertSame([320, 400, IMAGETYPE_JPEG], array_slice(getimagesizefromstring(Storage::disk('local')->get($identity->foto_miniatura_ruta)), 0, 3));
        $this->assertStringNotContainsString('Exif', $photo);
    }

    // CA-5
    public function test_el_complemento_es_opcional(): void
    {
        $this->submit($this->sentLink()['token'], ['ci_complemento' => ''])->assertCreated();

        $this->assertSame('7894561', app(CiCipher::class)->decrypt($this->identity()->ci_cifrado));
    }

    public function test_la_bitacora_registra_el_alta_sin_el_ci_ni_las_rutas(): void
    {
        $link = $this->sentLink();
        $this->submit($link['token'])->assertCreated();

        $log = DB::table('log')->where('tabla_afectada', 'identidad_estudiante')->first();
        $this->assertSame($this->docenteId, $log->id_usuario);
        $this->assertSame('CREAR', DB::table('accion')->where('id_accion', $log->id_accion)->value('operacion'));

        $after = json_decode($log->nuevo_valor, true);
        $this->assertSame('ENLACE_ESTUDIANTE', $after['origen']);
        $this->assertSame($link['id'], $after['id_enlace']);
        $this->assertSame($this->periodoActivoId, $after['id_gestion_periodo']);
        foreach (['7894561', 'identidad/fotos', (string) $this->identity()->ci_hmac] as $secret) {
            $this->assertStringNotContainsString($secret, $log->nuevo_valor);
        }
    }

    // CA-11 (solo la fecha, nunca el CI) · CA-12: reabrir o reenviar no duplica.
    public function test_reabrir_o_reenviar_un_enlace_usado_responde_ya_completado_sin_datos(): void
    {
        $link = $this->sentLink();
        $this->submit($link['token'])->assertCreated();
        $first = $this->identity();

        $reopened = $this->open($link['token'])->assertOk();
        $reopened->assertJsonPath('data.estado', 'USADO');
        $this->assertSame(
            ['estado', 'fecha_envio'],
            array_keys($reopened->json('data')),
            'Un enlace usado solo informa que el registro se envió y cuándo.'
        );
        $this->assertSame(
            Carbon::parse($first->fecha_envio)->toIso8601String(),
            Carbon::parse($reopened->json('data.fecha_envio'))->toIso8601String()
        );
        $this->postJson('/api/registro-identidad/foto', ['token' => $link['token']])->assertStatus(404);
        $this->submit($link['token'], ['ci_numero' => '1111111'])->assertOk()
            ->assertExactJson(['data' => ['estado' => 'YA_COMPLETADO'], 'mensaje' => 'Registro ya completado.']);

        $this->assertEquals($first, $this->identity());
        $this->assertCount(2, Storage::disk('local')->allFiles('identidad/fotos'), 'El reintento no deja fotos huérfanas.');
        $this->assertSame(1, DB::table('identidad_estudiante')->count());
    }

    // RNF-08: ninguna respuesta de la HU devuelve el CI, su huella ni lo cifrado, ni al registrar ni al reabrir.
    public function test_ninguna_respuesta_devuelve_el_ci_su_huella_ni_el_cifrado(): void
    {
        $link = $this->sentLink();
        $responses = [
            $this->open($link['token']),
            $this->submit($link['token']),
            $this->open($link['token']),
            $this->submit($link['token']),
        ];
        $identity = $this->identity();

        foreach ($responses as $response) {
            foreach (['7894561', '1B', (string) $identity->ci_hmac, (string) $identity->ci_cifrado, 'ci_'] as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
            }
        }
    }

    // CA-11, segunda parte: período nuevo, formulario vacío y registro nuevo.
    public function test_en_un_periodo_nuevo_el_estudiante_registra_de_nuevo(): void
    {
        $this->submit($this->sentLink()['token'])->assertCreated();

        $previousPeriod = (int) DB::table('grupo')->where('id_grupo', $this->grupoPeriodoAnteriorId)->value('id_gestion_periodo');
        $other = $this->sentLink(null, $this->grupoPeriodoAnteriorId);

        $this->open($other['token'])->assertOk()->assertJsonPath('data.estado', 'VIGENTE');
        $this->submit($other['token'], ['ci_numero' => '1234567', 'ci_complemento' => ''])->assertCreated();

        $this->assertSame('7894561-1B', app(CiCipher::class)->decrypt($this->identity()->ci_cifrado));
        $this->assertSame('1234567', app(CiCipher::class)->decrypt($this->identity($previousPeriod)->ci_cifrado));
    }

    // CA-12: si algo falla antes de guardar, no queda nada a medias.
    public function test_un_fallo_dentro_de_la_transaccion_no_deja_registro_ni_fotos_y_el_enlace_sigue_vigente(): void
    {
        $link = $this->sentLink();
        DB::table('accion')->where('operacion', 'CREAR')->update(['operacion' => 'CREAR_TMP']);
        $this->withoutExceptionHandling();

        try {
            $this->submit($link['token']);
            $this->fail('Debía fallar al registrar la bitácora.');
        } catch (\LogicException $expected) {
            // La operación de bitácora no existe: la transacción se deshace.
        }

        $this->assertNull($this->identity());
        $this->assertSame([], Storage::disk('local')->allFiles('identidad/fotos'));
        $this->assertSame(IdentityLink::SENT, $this->linkState($link['id']));
    }

    // CA-4 · CA-8
    public function test_sin_confirmacion_sin_ci_y_sin_foto_no_guarda_nada(): void
    {
        $link = $this->sentLink();

        $this->submit($link['token'], ['confirmacion' => null, 'ci_numero' => '', 'foto' => null])
            ->assertStatus(422)
            ->assertJsonPath('errors.confirmacion.0', 'Confirme que los datos son suyos.')
            ->assertJsonPath('errors.ci_numero.0', 'Ingrese su número de CI.')
            ->assertJsonPath('errors.foto.0', 'Falta la fotografía.');

        $this->assertNull($this->identity());
        $this->assertSame(IdentityLink::SENT, $this->linkState($link['id']));
    }

    // CA-4: más de 12.
    public function test_rechaza_un_ci_de_mas_de_12_caracteres(): void
    {
        $this->submit($this->sentLink()['token'], ['ci_numero' => '78945612345', 'ci_complemento' => 'AB'])
            ->assertStatus(422)
            ->assertJsonPath('errors.ci_numero.0', 'El CI no puede tener más de 12 caracteres.');

        $this->assertNull($this->identity());
    }

    public function test_rechaza_letras_en_el_numero_y_simbolos_en_el_complemento(): void
    {
        $token = $this->sentLink()['token'];

        $this->submit($token, ['ci_numero' => '78A4561'])->assertStatus(422)
            ->assertJsonPath('errors.ci_numero.0', 'El número de CI solo lleva dígitos.');
        $this->submit($token, ['ci_complemento' => '1#'])->assertStatus(422)
            ->assertJsonPath('errors.ci_complemento.0', 'El complemento solo lleva letras o números (hasta 2).');
    }

    // Una sola regla de formato (CiNumber::fromString): número y complemento se unen antes de validar.
    public function test_el_numero_y_el_complemento_se_unen_con_la_misma_regla_del_servidor(): void
    {
        $token = $this->sentLink()['token'];

        $this->submit($token, ['ci_numero' => ' 789 4561 ', 'ci_complemento' => ' 1b '])->assertCreated();

        $this->assertSame(
            app(CiFingerprint::class)->of(CiNumber::fromString('7894561-1B')),
            $this->identity()->ci_hmac
        );
    }

    // CA-6: el servidor mira el contenido real.
    public function test_rechaza_un_archivo_que_no_es_una_imagen_real_aunque_se_llame_jpg(): void
    {
        $token = $this->sentLink()['token'];

        $this->submit($token, ['foto' => UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo "hola";')])
            ->assertStatus(422)->assertJsonPath('errors.foto.0', 'Formato no permitido. Use JPG o PNG.');
        $this->submit($token, ['foto' => UploadedFile::fake()->image('foto.gif', 600, 800)])
            ->assertStatus(422)->assertJsonPath('errors.foto.0', 'Formato no permitido. Use JPG o PNG.');

        $this->assertSame([], Storage::disk('local')->allFiles('identidad/fotos'));
    }

    // CA-7
    public function test_rechaza_una_foto_de_mas_de_9_mb(): void
    {
        $this->submit($this->sentLink()['token'], ['foto' => UploadedFile::fake()->image('foto.jpg', 600, 800)->size(9319)])
            ->assertStatus(422)->assertJsonPath('errors.foto.0', 'La foto supera 9 MB.');
    }

    public function test_acepta_una_foto_de_exactamente_9_mb(): void
    {
        $this->submit($this->sentLink()['token'], ['foto' => UploadedFile::fake()->image('foto.jpg', 600, 800)->size(9216)])
            ->assertCreated();
    }

    public function test_rechaza_una_foto_de_mas_de_20_megapixeles_y_dice_como_tomarla(): void
    {
        $this->submit($this->sentLink()['token'], ['foto' => UploadedFile::fake()->image('foto.jpg', 5001, 4000)])
            ->assertStatus(422)->assertJsonPath(
                'errors.foto.0',
                'La foto tiene demasiada resolución (máximo 20 MP). Tómela en el modo normal de la cámara.'
            );

        $this->assertSame([], Storage::disk('local')->allFiles('identidad/fotos'));
    }

    public function test_rechaza_una_foto_demasiado_pequena(): void
    {
        $this->submit($this->sentLink()['token'], ['foto' => UploadedFile::fake()->image('foto.jpg', 100, 120)])
            ->assertStatus(422)
            ->assertJsonPath('errors.foto.0', 'La foto es muy pequeña. Use una de al menos 240 × 300 píxeles.');
    }

    // CA-3: el token se revisa al enviar, no al abrir.
    public function test_si_el_enlace_se_revoca_con_el_formulario_abierto_el_envio_se_rechaza(): void
    {
        $link = $this->sentLink();
        $this->open($link['token'])->assertOk()->assertJsonPath('data.estado', 'VIGENTE');

        DB::table('enlace_registro_identidad')->where('id_enlace', $link['id'])->update(['estado' => IdentityLink::REVOKED]);

        $this->submit($link['token'])->assertStatus(410);
        $this->assertNull($this->identity());
        $this->assertSame([], Storage::disk('local')->allFiles('identidad/fotos'));
    }

    public function test_el_estudiante_sale_del_enlace_no_de_lo_que_manda_el_navegador(): void
    {
        $other = $this->createStudentInGroup($this->grupoPropioId, '202210444');

        $this->submit($this->sentLink()['token'], ['id_estudiante' => $other, 'cod_sis' => '202210444'])->assertCreated();

        $this->assertNotNull($this->identity());
        $this->assertSame(0, DB::table('identidad_estudiante')->where('id_estudiante', $other)->count());
    }

    public function test_dos_estudiantes_con_el_mismo_ci_no_se_rechazan(): void
    {
        $other = $this->createStudentInGroup($this->grupoPropioId, '202210444');
        $this->submit($this->sentLink()['token'])->assertCreated();
        $link = $this->createIdentityLink($other, $this->grupoPropioId, $this->docenteId);

        $this->submit($link['token'])->assertCreated();

        $this->assertSame(1, DB::table('identidad_estudiante')->select('ci_hmac')->distinct()->count('ci_hmac'));
    }

    public function test_limita_los_intentos_por_ip(): void
    {
        config(['sciem.rate_limits.identidad_ip' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->open(IdentityToken::generate()['token'])->assertNotFound();
        }

        $this->open(IdentityToken::generate()['token'])->assertStatus(429);
    }

    public function test_el_comando_de_compresion_no_toca_una_foto_ya_procesada(): void
    {
        $this->submit($this->sentLink()['token'], [
            'foto' => $this->photoUpload($this->withOrientation($this->jpegBytes(2048, 1536), 6), 'rostro.jpg'),
        ])->assertCreated();

        $row = $this->identity();
        $disk = Storage::disk(IdentityPhotoStorage::DISK);
        $photo = $disk->get($row->foto_ruta);
        $this->assertSame([800, 1000], array_slice(getimagesize($disk->path($row->foto_ruta)), 0, 2));
        $this->assertStringNotContainsString('Exif', $photo);
        $this->assertSame('image/jpeg', $disk->mimeType($row->foto_ruta));

        $this->artisan('sciem:comprimir-imagenes', ['--aplicar' => true])->assertExitCode(0);

        $this->assertSame($row->foto_ruta, $this->identity()->foto_ruta);
        $this->assertSame($photo, $disk->get($row->foto_ruta));
    }

    public function test_el_comando_comprime_una_foto_de_identidad_que_no_salio_de_face_photo(): void
    {
        $this->submit($this->sentLink()['token'])->assertCreated();
        $row = $this->identity();
        $disk = Storage::disk(IdentityPhotoStorage::DISK);
        $disk->put($row->foto_ruta, $this->jpegBytes(2600, 3200));

        $this->artisan('sciem:comprimir-imagenes', ['--aplicar' => true])->assertExitCode(0);

        $path = $this->identity()->foto_ruta;
        $this->assertNotSame($row->foto_ruta, $path);
        $this->assertStringStartsWith(IdentityPhotoStorage::DIRECTORY . '/', $path);
        $this->assertSame(2048, getimagesize($disk->path($path))[1]);
        $this->assertSame($row->foto_miniatura_ruta, $this->identity()->foto_miniatura_ruta);
    }
}
