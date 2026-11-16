<?php

namespace Database\Seeders;

use App\Domain\Company\Actions\CreateCompanyAction;
use App\Domain\Company\Models\Company;
use App\Domain\Security\SystemRole;
use App\Domain\Users\Actions\CreateCompanyUserAction;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Datos de demostración para desarrollo local. Contraseña de todos: password.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder no se ejecuta en producción.');
        }

        $this->call(PermissionSeeder::class);

        if (Company::query()->where('ruc', '20131312955')->exists()) {
            $this->call([DemoCatalogSeeder::class, DemoInventorySeeder::class, DemoSalesSeeder::class]);

            return;
        }

        $admin = User::factory()->create([
            'name' => 'Administrador Demo',
            'email' => 'admin@demo.test',
        ]);

        $company = app(CreateCompanyAction::class)->execute($admin, [
            'ruc' => '20131312955',
            'business_name' => 'EMPRESA DEMOSTRACIÓN S.A.C.',
            'trade_name' => 'Demo',
        ]);

        $createUser = app(CreateCompanyUserAction::class);

        foreach ([
            ['Supervisor Demo', 'supervisor@demo.test', SystemRole::Supervisor],
            ['Vendedor Demo', 'vendedor@demo.test', SystemRole::Seller],
            ['Cajero Demo', 'cajero@demo.test', SystemRole::Cashier],
        ] as [$name, $email, $role]) {
            $createUser->execute($company, [
                'name' => $name,
                'email' => $email,
                'password' => 'password',
                'roles' => [$role->value],
            ]);
        }

        $this->call([DemoCatalogSeeder::class, DemoInventorySeeder::class, DemoSalesSeeder::class]);
    }
}
