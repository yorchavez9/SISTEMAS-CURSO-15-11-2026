<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\CompanyRoles;
use App\Domain\Security\CompanyRoleService;
use App\Domain\Security\PermissionCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRoleRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly CompanyRoleService $roles,
    ) {}

    public function index(): Response
    {
        $company = $this->context->companyOrFail();
        $teamKey = config('permission.column_names.team_foreign_key');

        $userCounts = DB::table('model_has_roles')
            ->where($teamKey, $company->id)
            ->groupBy('role_id')
            ->pluck(DB::raw('count(*) as total'), 'role_id');

        $roles = CompanyRoles::available($company)
            ->with('permissions:id,name')
            ->orderBy('name')
            ->get()
            // Primero los roles del sistema, luego los propios de la empresa.
            ->sortBy(fn (Role $role) => CompanyRoles::isSystemRole($role) ? 0 : 1)
            ->values()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'is_system' => CompanyRoles::isSystemRole($role),
                'permissions' => $role->permissions->pluck('name')->values()->all(),
                'users_count' => (int) ($userCounts[$role->id] ?? 0),
            ]);

        return Inertia::render('admin/roles/index', [
            'roles' => $roles,
            'catalog' => collect(PermissionCatalog::groups())
                ->map(fn (array $group, string $key) => [
                    'key' => $key,
                    'label' => $group['label'],
                    'permissions' => collect($group['permissions'])
                        ->map(fn (string $label, string $name) => ['name' => $name, 'label' => $label])
                        ->values(),
                ])
                ->values(),
        ]);
    }

    public function store(SaveRoleRequest $request): RedirectResponse
    {
        $this->roles->create($this->context->companyOrFail(), $request->string('name'), $request->permissions());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol creado.']);

        return back();
    }

    public function update(SaveRoleRequest $request, int $role): RedirectResponse
    {
        $company = $this->context->companyOrFail();

        $this->roles->update($company, $this->findCompanyRole($role), $request->string('name'), $request->permissions());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol actualizado.']);

        return back();
    }

    public function destroy(int $role): RedirectResponse
    {
        $company = $this->context->companyOrFail();

        $this->roles->delete($company, $this->findCompanyRole($role));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol eliminado.']);

        return back();
    }

    /**
     * Roles visibles para la empresa activa; de otra empresa → 404.
     */
    private function findCompanyRole(int $id): Role
    {
        /** @var Role */
        return CompanyRoles::available($this->context->companyOrFail())->findOrFail($id);
    }
}
