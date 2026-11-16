<?php

namespace App\Http\Requests\Admin;

use App\Concerns\PasswordValidationRules;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\CompanyRoles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyUserRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $roles = CompanyRoles::available(app(CompanyContext::class)->companyOrFail())->pluck('name')->all();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => $this->passwordRules(),
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($roles)],
            'establishments' => ['nullable', 'array'],
            'establishments.*' => ['integer', 'distinct', Rule::exists('establishments', 'id')->where('company_id', app(CompanyContext::class)->id())],
        ];
    }

    /**
     * @return array{name: string, email: string, password: string, roles: list<string>, establishments: list<int>}
     */
    public function toData(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'email' => $this->string('email')->toString(),
            'password' => $this->string('password')->toString(),
            'roles' => $this->roleNames(),
            'establishments' => $this->establishmentIds(),
        ];
    }

    /**
     * @return list<int>
     */
    private function establishmentIds(): array
    {
        $ids = $this->validated('establishments', []);

        return is_array($ids) ? array_values(array_map('intval', array_filter($ids, 'is_numeric'))) : [];
    }

    /**
     * @return list<string>
     */
    private function roleNames(): array
    {
        $roles = $this->validated('roles');

        return is_array($roles) ? array_values(array_filter($roles, 'is_string')) : [];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'email' => 'correo electrónico',
            'password' => 'contraseña',
            'roles' => 'roles',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Ya existe un usuario con este correo.',
            'roles.required' => 'Asigna al menos un rol.',
        ];
    }
}
