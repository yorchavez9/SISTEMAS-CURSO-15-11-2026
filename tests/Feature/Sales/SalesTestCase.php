<?php

namespace Tests\Feature\Sales;

use App\Domain\Cash\Models\CashRegister;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Cash\Services\CashRegisterService;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Services\CustomerService;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Sales\Actions\ConfirmSaleAction;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Services\PaymentMethodService;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Feature\Inventory\InventoryTestCase;

abstract class SalesTestCase extends InventoryTestCase
{
    protected CashRegister $register;

    protected Customer $finalConsumer;

    protected Customer $rucCustomer;

    protected Customer $dniCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->register, $this->finalConsumer, $this->rucCustomer, $this->dniCustomer] = $this->inContext(function () {
            $main = Establishment::query()->where('cod_local', '0000')->firstOrFail();
            $this->company->forceFill(['default_establishment_id' => $main->id])->save();

            // Series de la sucursal principal (como tras sincronizar con la API).
            DocumentSeries::create(['establishment_id' => $main->id, 'document_type' => SeriesType::Invoice, 'series' => 'F001', 'is_default' => true, 'is_active' => true]);
            DocumentSeries::create(['establishment_id' => $main->id, 'document_type' => SeriesType::Receipt, 'series' => 'B001', 'is_default' => true, 'is_active' => true]);

            // La emisión electrónica se prueba aparte (BillingTest): aquí no se llama a la API.
            app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => false]);

            return [
                app(CashRegisterService::class)->ensureDefaultFor($main),
                app(CustomerService::class)->finalConsumer(),
                Customer::create(['document_type' => IdentityDocumentType::Ruc, 'document_number' => '20100070970', 'name' => 'CLIENTE SAC']),
                Customer::create(['document_type' => IdentityDocumentType::Dni, 'document_number' => '45678912', 'name' => 'JUAN PEREZ']),
            ];
        });
    }

    protected function openSession(?User $user = null, string $amount = '100'): CashSession
    {
        return $this->inContext(fn () => app(CashSessionService::class)->open($user ?? $this->admin, $this->register, $amount));
    }

    protected function cashMethod(): PaymentMethod
    {
        return $this->inContext(fn () => app(PaymentMethodService::class)->cash());
    }

    protected function methodNamed(string $name): PaymentMethod
    {
        return $this->inContext(function () use ($name) {
            app(PaymentMethodService::class)->ensureDefaults();

            return PaymentMethod::query()->where('name', $name)->firstOrFail();
        });
    }

    protected function withStock(Product $product, string $quantity, string $cost = '5'): void
    {
        $this->inContext(fn () => app(InventoryService::class)->move($this->main, MovementType::Entry, [
            ['product' => $product, 'quantity' => $quantity, 'unit_cost' => $cost],
        ]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function saleData(Product $product, string $quantity = '2', array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => (string) Str::uuid(),
            'document_kind' => DocumentKind::Receipt,
            'customer_id' => $this->finalConsumer->id,
            'payment_condition' => PaymentCondition::Cash,
            'price_list_id' => null,
            'global_discount' => '0',
            'notes' => null,
            'items' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => null, 'discount' => null]],
            'payments' => [],
            'installments' => [],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function confirm(array $data, ?User $user = null): Sale
    {
        $user ??= $this->admin;

        return $this->inContext(function () use ($user, $data) {
            auth()->setUser($user);

            return app(ConfirmSaleAction::class)->execute($user, $data);
        });
    }

    /**
     * @return list<array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}>
     */
    protected function cashPayment(string $amount, ?string $received = null): array
    {
        return [['payment_method_id' => $this->cashMethod()->id, 'amount' => $amount, 'received_amount' => $received, 'reference' => null]];
    }
}
