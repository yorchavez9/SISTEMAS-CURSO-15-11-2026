<?php

namespace App\Http\Requests\Configuration;

use App\Domain\Company\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveEstablishmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.company.manage') ?? false;
    }

    public function creating(): bool
    {
        return $this->isMethod('post');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cod_local' => $this->creating()
                ? ['required', 'digits:4', Rule::unique('establishments', 'cod_local')->where('company_id', app(CompanyContext::class)->id())]
                : ['prohibited'],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'ubigeo' => ['required', 'digits:6'],
            'is_main' => ['boolean'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * @return array{name: string, address: string, ubigeo: string, is_main: bool, phone: string|null, email: string|null}
     */
    public function toData(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'address' => mb_strtoupper($this->string('address')->trim()->toString()),
            'ubigeo' => $this->string('ubigeo')->toString(),
            'is_main' => $this->boolean('is_main'),
            'phone' => $this->filled('phone') ? $this->string('phone')->trim()->toString() : null,
            'email' => $this->filled('email') ? $this->string('email')->trim()->toString() : null,
        ];
    }

    public function codLocal(): string
    {
        return $this->string('cod_local')->toString();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'cod_local' => 'código de establecimiento', 'name' => 'nombre', 'address' => 'dirección',
            'ubigeo' => 'ubigeo', 'phone' => 'teléfono', 'email' => 'correo',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['cod_local.unique' => 'Ya existe una sucursal con ese código.'];
    }
}
