<?php

namespace App\Http\Requests\Academic;

use App\Support\Identity\CiNumber;
use App\Support\Identity\InvalidCiException;
use App\Support\Uploads\PhotoLimit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Enviar el registro de identidad (HU-069). Ruta pública: el token es el permiso.
 *
 * Repite en el servidor todas las validaciones del formulario (CA-4 a CA-8): el navegador puede saltárselas.
 * `mimetypes` mira el contenido real del archivo, no su extensión; FacePhoto vuelve a revisarlo al abrirlo.
 */
class StoreIdentityRegistrationRequest extends FormRequest
{
    private ?CiNumber $ci = null;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:64'],
            'confirmacion' => ['accepted'],
            'ci_numero' => ['required', 'string', 'max:40'],
            'ci_complemento' => ['nullable', 'string', 'max:10'],
            'foto' => ['required', 'file', 'mimetypes:image/jpeg,image/png', 'max:' . PhotoLimit::kilobytes()],
        ];
    }

    public function messages(): array
    {
        $tooHeavy = 'La foto supera ' . PhotoLimit::label() . '.';

        return [
            'confirmacion.accepted' => 'Confirme que los datos son suyos.',
            'ci_numero.required' => 'Ingrese su número de CI.',
            'ci_numero.max' => 'El CI no puede tener más de ' . CiNumber::MAX_LENGTH . ' caracteres.',
            'ci_complemento.max' => 'El complemento tiene a lo sumo ' . CiNumber::MAX_COMPLEMENT_LENGTH . ' caracteres.',
            'foto.required' => 'Falta la fotografía.',
            'foto.file' => 'Falta la fotografía.',
            'foto.uploaded' => $tooHeavy,
            'foto.mimetypes' => 'Formato no permitido. Use JPG o PNG.',
            'foto.max' => $tooHeavy,
        ];
    }

    /**
     * El formulario manda el número y el complemento por separado; aquí se unen en «número-complemento» y el
     * formato lo decide una sola regla: CiNumber::fromString, la misma que usa ValidCi y la puerta.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['ci_numero', 'ci_complemento'])) {
                return;
            }

            try {
                $this->ci = CiNumber::fromString($this->joinedCi());
            } catch (InvalidCiException $exception) {
                [$field, $message] = $this->ciError($exception->reason());
                $validator->errors()->add($field, $message);
            }
        });
    }

    public function token(): string
    {
        return (string) $this->validated()['token'];
    }

    public function ci(): CiNumber
    {
        return $this->ci ?? CiNumber::fromString($this->joinedCi());
    }

    public function photoPath(): string
    {
        return (string) $this->file('foto')->getRealPath();
    }

    private function joinedCi(): string
    {
        $complement = trim((string) $this->input('ci_complemento'));

        return trim((string) $this->input('ci_numero')) . ($complement === '' ? '' : '-' . $complement);
    }

    /** @return array{0: string, 1: string} campo y mensaje */
    private function ciError(string $reason): array
    {
        switch ($reason) {
            case InvalidCiException::EMPTY:
                return ['ci_numero', 'Ingrese su número de CI.'];
            case InvalidCiException::NUMBER_FORMAT:
                return ['ci_numero', 'El número de CI solo lleva dígitos.'];
            case InvalidCiException::COMPLEMENT_FORMAT:
                return ['ci_complemento', 'El complemento solo lleva letras o números (hasta 2).'];
            default:
                return ['ci_numero', 'El CI no puede tener más de ' . CiNumber::MAX_LENGTH . ' caracteres.'];
        }
    }
}
