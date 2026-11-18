<?php

namespace Tests;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\SystemRole;
use App\Integrations\SunatApi\AllowedBaseUrls;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Sleep;
use Laravel\Fortify\Features;
use Spatie\Permission\Models\Permission;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Ninguna prueba sale a internet: toda llamada HTTP debe estar fingida.
        Http::preventStrayRequests();

        // Independientes de un `npm run dev` abierto (public/hot).
        Vite::useHotFile(storage_path('framework/testing/sin-vite-dev'));

        // La emisión en tiempo real espera entre consultas: en pruebas, sin dormir.
        Sleep::fake();
        // Sin DNS real: los hosts de prueba resuelven a una IP pública.
        AllowedBaseUrls::resolveUsing(fn (string $host): array => ['93.184.216.34']);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function seedPermissions(): void
    {
        if (! Permission::query()->exists()) {
            $this->seed(PermissionSeeder::class);
        }
    }

    /**
     * Usuario con acceso activo a una empresa y el rol indicado en ella.
     */
    protected function companyUser(
        SystemRole $role = SystemRole::Administrator,
        ?Company $company = null,
        bool $active = true,
    ): User {
        $this->seedPermissions();

        $company ??= Company::factory()->create();
        $user = User::factory()->create(['default_company_id' => $company->id]);
        $company->users()->attach($user->id, ['is_active' => $active]);

        app(CompanyContext::class)->run($company, fn () => $user->assignRole($role->value));

        return $user->fresh() ?? $user;
    }
}
