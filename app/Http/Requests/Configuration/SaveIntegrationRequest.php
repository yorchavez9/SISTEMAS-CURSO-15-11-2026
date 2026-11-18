<?php

namespace App\Http\Requests\Configuration;

use App\Integrations\SunatApi\AllowedBaseUrls;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SaveIntegrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.integration.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'base_url' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                $problem = is_string($value) ? AllowedBaseUrls::problem($value) : 'URL inválida.';

                if ($problem !== null) {
                    $fail($problem);
                }
            }],
            'api_key' => ['required', 'string', 'min:4', 'max:255'],
            // Vacío = conservar el secret vigente (el formulario nunca lo muestra).
            'api_secret' => ['nullable', 'string', 'min:4', 'max:255'],
        ];
    }

    /**
     * @return array{base_url: string, api_key: string, api_secret: string|null}
     */
    public function toData(): array
    {
        return [
            'base_url' => rtrim($this->string('base_url')->trim()->toString(), '/'),
            'api_key' => $this->string('api_key')->trim()->toString(),
            'api_secret' => $this->filled('api_secret') ? $this->string('api_secret')->trim()->toString() : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['base_url' => 'URL de la API', 'api_key' => 'API KEY', 'api_secret' => 'API SECRET'];
    }
}
