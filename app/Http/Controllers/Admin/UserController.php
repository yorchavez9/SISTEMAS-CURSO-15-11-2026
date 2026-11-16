<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\CompanyRoles;
use App\Domain\Users\Actions\CreateCompanyUserAction;
use App\Domain\Users\Actions\UpdateCompanyUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCompanyUserRequest;
use App\Http\Requests\Admin\UpdateCompanyUserRequest;
use App\Http\Support\ListQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): Response
    {
        $company = $this->context->companyOrFail();
        $query = ListQuery::from($request, ['name', 'email', 'last_login_at'], 'name', filterKeys: ['status']);
        $teamKey = config('permission.column_names.team_foreign_key');

        $users = $company->users()
            ->select(['users.id', 'users.name', 'users.email', 'users.last_login_at'])
            ->when($query->search, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('users.name', 'like', $query->likePattern())
                ->orWhere('users.email', 'like', $query->likePattern())))
            ->when(($query->filters['status'] ?? null) === 'activos', fn (Builder $q) => $q->where('company_user.is_active', true))
            ->when(($query->filters['status'] ?? null) === 'inactivos', fn (Builder $q) => $q->where('company_user.is_active', false))
            ->orderBy("users.{$query->sort}", $query->direction)
            ->paginate($query->perPage)
            ->withQueryString();

        // Roles de cada usuario en ESTA empresa (una sola consulta).
        $rolesByUser = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->where("model_has_roles.{$teamKey}", $company->id)
            ->whereIn('model_has_roles.model_id', $users->getCollection()->pluck('id'))
            ->get(['model_has_roles.model_id', 'roles.name'])
            ->groupBy('model_id')
            ->map(fn ($rows) => $rows->pluck('name')->sort()->values()->all());

        $access = app(EstablishmentAccess::class);

        $users->through(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->getRelationValue('pivot')?->getAttribute('is_active'),
            'roles' => $rolesByUser->get($user->id, []),
            'establishments' => $access->assignedIdsFor($user),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'is_current' => $user->id === $request->user()?->id,
        ]);

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'query' => $query->toArray(),
            'roles' => CompanyRoles::available($company)->orderBy('name')->pluck('name'),
            'establishments' => Establishment::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'cod_local'])
                ->map(fn (Establishment $e) => ['id' => $e->id, 'label' => "{$e->name} ({$e->cod_local})"]),
        ]);
    }

    public function store(StoreCompanyUserRequest $request, CreateCompanyUserAction $createUser): RedirectResponse
    {
        $createUser->execute($this->context->companyOrFail(), $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Usuario creado.']);

        return back();
    }

    public function update(UpdateCompanyUserRequest $request, int $user, UpdateCompanyUserAction $updateUser): RedirectResponse
    {
        $company = $this->context->companyOrFail();

        // Solo usuarios de la empresa activa: otro id da 404.
        $member = $company->users()->findOrFail($user);

        /** @var User $actor */
        $actor = $request->user();

        $updateUser->execute($company, $actor, $member, $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Usuario actualizado.']);

        return back();
    }
}
