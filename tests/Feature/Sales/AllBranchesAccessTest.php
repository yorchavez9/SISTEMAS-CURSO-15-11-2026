<?php

namespace Tests\Feature\Sales;

use App\Domain\Cash\Models\CashRegister;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Security\SystemRole;

/**
 * «Vender y abrir caja en todas las sucursales»: el Administrador opera en
 * cualquier sucursal aunque su asignación lo limite a algunas.
 */
class AllBranchesAccessTest extends SalesTestCase
{
    public function test_administrator_operates_in_every_branch_even_if_assigned_to_one(): void
    {
        [$main, $north] = $this->inContext(fn () => [
            Establishment::query()->where('cod_local', '0000')->firstOrFail(),
            Establishment::query()->where('cod_local', '0001')->firstOrFail(),
        ]);
        $northRegister = $this->inContext(fn () => CashRegister::create(['establishment_id' => $north->id, 'name' => 'Caja Norte']));

        // Administrador asignado solo a la principal.
        $this->inContext(fn () => app(EstablishmentAccess::class)->assign($this->admin, [$main->id]));
        $this->assertTrue($this->inContext(fn () => app(EstablishmentAccess::class)->allows($this->admin, $north->id)));

        $this->actingAs($this->admin)->post(route('cash.open'), ['cash_register_id' => $northRegister->id, 'opening_amount' => '50'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($this->inContext(fn () => $northRegister->openSession()->first()));
    }

    public function test_without_the_permission_the_assignment_still_restricts(): void
    {
        [$main, $north] = $this->inContext(fn () => [
            Establishment::query()->where('cod_local', '0000')->firstOrFail(),
            Establishment::query()->where('cod_local', '0001')->firstOrFail(),
        ]);
        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->inContext(fn () => app(EstablishmentAccess::class)->assign($cashier, [$main->id]));

        $this->assertFalse($this->inContext(fn () => app(EstablishmentAccess::class)->allows($cashier, $north->id)));
        $this->assertTrue($this->inContext(fn () => app(EstablishmentAccess::class)->allows($cashier, $main->id)));
    }
}
