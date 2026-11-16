<?php

namespace App\Http\Requests\Admin;

use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\PermissionCatalog;
use App\Domain\Security\SystemRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('roles.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $teamKey = config('permission.column_names.team_foreign_key');
        $companyId = app(CompanyContext::class)->id();
        $roleId = $this->route('role');

        return [
            'name' => [
                'required', 'string', 'max:60',
                Rule::notIn(SystemRole::names()),
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->where($teamKey, $companyId)
                    ->ignore($roleId),
            ],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::all())],
        ];
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        $permissions = $this->validated('permissions', []);

        return is_array($permissions) ? array_values(array_filter($permissions, 'is_string')) : [];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nombre del rol', 'permissions' => 'permisos'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.not_in' => 'Ese nombre está reservado para un rol del sistema.',
            'name.unique' => 'Ya existe un rol con ese nombre.',
        ];
    }
}
