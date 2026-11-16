<?php

namespace Tests\Feature\Customers;

use App\Domain\Company\Actions\CreateCompanyAction;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Security\SystemRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = $this->companyUser(SystemRole::Seller);
        $this->company = Company::query()->findOrFail($this->seller->default_company_id);
    }

    private function inContext(callable $callback): mixed
    {
        return app(CompanyContext::class)->run($this->company, $callback);
    }

    public function test_seller_registers_a_company_customer_with_addresses()
    {
        $this->actingAs($this->seller)
            ->post(route('customers.store'), [
                'document_type' => '6',
                'document_number' => '20131312955',
                'name' => 'sunat',
                'email' => 'Compras@Example.com',
                'source' => 'consulta_api',
                'addresses' => [
                    ['address' => 'av. principal 1', 'ubigeo' => '150101', 'is_fiscal' => false],
                    ['address' => 'almacén 2', 'ubigeo' => '', 'is_fiscal' => false],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('customers.index'));

        $this->inContext(function () {
            $customer = Customer::query()->with('addresses')->firstOrFail();

            $this->assertSame(IdentityDocumentType::Ruc, $customer->document_type);
            $this->assertSame('SUNAT', $customer->name);
            $this->assertSame('compras@example.com', $customer->email);
            $this->assertNotNull($customer->verified_at);
            $this->assertSame(['AV. PRINCIPAL 1', 'ALMACÉN 2'], $customer->addresses->pluck('address')->all());
            // Ninguna marcada como fiscal: la primera pasa a serlo.
            $this->assertSame([true, false], $customer->addresses->pluck('is_fiscal')->all());
        });
    }

    public function test_document_numbers_are_validated_by_type()
    {
        $cases = [
            ['6', '20131312954'], // dígito verificador incorrecto
            ['1', '1234567'],     // DNI de 7 dígitos
            ['7', 'A1'],          // pasaporte demasiado corto
        ];

        foreach ($cases as [$type, $number]) {
            $this->actingAs($this->seller)
                ->post(route('customers.store'), ['document_type' => $type, 'document_number' => $number, 'name' => 'X'])
                ->assertSessionHasErrors('document_number');
        }

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_a_document_identifies_a_single_customer()
    {
        $payload = ['document_type' => '1', 'document_number' => '45678912', 'name' => 'Juan Pérez'];

        $this->actingAs($this->seller)->post(route('customers.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->seller)->post(route('customers.store'), $payload)->assertSessionHasErrors('document_number');

        $this->assertDatabaseCount('customers', 1);
    }

    public function test_a_deleted_customer_is_restored_when_registered_again()
    {
        $payload = ['document_type' => '1', 'document_number' => '45678912', 'name' => 'Juan Pérez'];
        $this->actingAs($this->seller)->post(route('customers.store'), $payload);
        $customer = $this->inContext(fn () => Customer::query()->firstOrFail());

        $this->actingAs($this->seller)->delete(route('customers.destroy', $customer->id))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('customers', ['id' => $customer->id]);

        $this->actingAs($this->seller)->post(route('customers.store'), array_merge($payload, ['name' => 'Juan Pérez Actualizado']))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('customers', 1);
        $this->assertSame('JUAN PÉREZ ACTUALIZADO', $this->inContext(fn () => Customer::query()->firstOrFail()->name));
    }

    public function test_the_document_cannot_be_changed_on_update()
    {
        $this->actingAs($this->seller)->post(route('customers.store'), ['document_type' => '1', 'document_number' => '45678912', 'name' => 'Juan']);
        $customer = $this->inContext(fn () => Customer::query()->firstOrFail());

        $this->actingAs($this->seller)
            ->put(route('customers.update', $customer->id), ['document_number' => '11111111', 'name' => 'Juan'])
            ->assertSessionHasErrors('document_number');
    }

    public function test_new_companies_get_the_final_consumer_which_cannot_be_deleted()
    {
        $this->seedPermissions();
        $owner = User::factory()->create();
        $company = app(CreateCompanyAction::class)->execute($owner, ['ruc' => '20100070970', 'business_name' => 'Otra']);

        $finalConsumer = app(CompanyContext::class)->run($company, fn () => Customer::query()->firstOrFail());
        $this->assertTrue($finalConsumer->isFinalConsumer());

        $this->actingAs($owner)
            ->delete(route('customers.destroy', $finalConsumer->id))
            ->assertSessionHasErrors('customer');
    }

    public function test_customers_of_another_company_are_not_reachable()
    {
        $other = $this->companyUser();
        $otherCompany = Company::query()->findOrFail($other->default_company_id);
        $foreign = app(CompanyContext::class)->run($otherCompany, fn () => Customer::create([
            'document_type' => IdentityDocumentType::Dni, 'document_number' => '45678912', 'name' => 'AJENO',
        ]));

        $this->actingAs($this->seller)->get(route('customers.edit', $foreign->id))->assertNotFound();
        $this->actingAs($this->seller)->put(route('customers.update', $foreign->id), ['name' => 'X'])->assertNotFound();
        $this->actingAs($this->seller)->delete(route('customers.destroy', $foreign->id))->assertNotFound();

        // El mismo documento puede existir en otra empresa.
        $this->actingAs($this->seller)
            ->post(route('customers.store'), ['document_type' => '1', 'document_number' => '45678912', 'name' => 'PROPIO'])
            ->assertSessionHasNoErrors();
    }
}
