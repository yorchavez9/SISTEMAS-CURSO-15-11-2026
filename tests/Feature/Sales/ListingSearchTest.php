<?php

namespace Tests\Feature\Sales;

use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Models\Sale;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Búsqueda (ramas indexadas con UNION) y paginación diferida de los
 * listados de ventas y comprobantes (App\Support\FastListing).
 */
class ListingSearchTest extends SalesTestCase
{
    /** @var array{ruc: Sale, dni: Sale, varios: Sale} */
    private array $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $product = $this->product('LST-1');
        $this->withStock($product, '100');
        $this->openSession();

        $this->sales = [
            'ruc' => $this->confirm($this->saleData($product, '1', ['document_kind' => DocumentKind::Invoice, 'customer_id' => $this->rucCustomer->id, 'payments' => $this->cashPayment('10.00')])),
            'dni' => $this->confirm($this->saleData($product, '1', ['customer_id' => $this->dniCustomer->id, 'payments' => $this->cashPayment('10.00')])),
            'varios' => $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')])),
        ];

        // Números de comprobante como tras la emisión.
        $this->inContext(function () {
            ElectronicDocument::query()->where('source_id', $this->sales['ruc']->id)->update(['number' => 57]);
            ElectronicDocument::query()->where('source_id', $this->sales['dni']->id)->update(['number' => 880]);
        });
    }

    /**
     * @return list<int>
     */
    private function saleIds(string $query): array
    {
        $ids = [];
        $this->actingAs($this->admin)->get('/ventas?'.$query)->assertOk()
            ->assertInertia(function (Assert $p) use (&$ids) {
                $ids = array_column($p->toArray()['props']['sales']['data'], 'id');
            });

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function documentNumbers(string $query): array
    {
        $numbers = [];
        $this->actingAs($this->admin)->get('/comprobantes?'.$query)->assertOk()
            ->assertInertia(function (Assert $p) use (&$numbers) {
                $numbers = array_column($p->toArray()['props']['documents']['data'], 'number');
            });

        return $numbers;
    }

    public function test_sales_search_by_number_name_and_document(): void
    {
        ['ruc' => $ruc, 'dni' => $dni] = $this->sales;

        $this->assertSame([$dni->id], $this->saleIds('search=PEREZ'), 'Nombre (contiene).');
        $this->assertSame([$ruc->id], $this->saleIds('search=2010007'), 'Documento (prefijo).');
        $this->assertSame([$dni->id], $this->saleIds('search=45678912'), 'DNI completo.');
        $this->assertSame([$ruc->id], $this->saleIds('search='.$ruc->sale_number), 'Número de venta.');
        $this->assertSame([], $this->saleIds('search=NO-EXISTE'));

        // Combinado con filtros y orden.
        $this->assertSame([$ruc->id], $this->saleIds('search=SAC&kind=factura'));
        $this->assertSame([], $this->saleIds('search=SAC&kind=boleta'));
    }

    public function test_sales_pagination_keeps_order_and_total(): void
    {
        $all = $this->saleIds('per_page=15');
        $this->assertCount(3, $all);
        $this->assertSame(array_values(array_reverse(array_map(fn (Sale $s) => $s->id, array_values($this->sales)))), $all, 'Más reciente primero.');

        // Página más allá del final: vacía, sin error, con el total correcto.
        $this->actingAs($this->admin)->get('/ventas?page=9')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('sales.total', 3)->where('sales.data', [])->etc());

        $this->assertSame([$this->sales['varios']->id, $this->sales['dni']->id, $this->sales['ruc']->id], $this->saleIds('sort=sale_number&direction=desc'));
        $this->assertSame([$this->sales['ruc']->id, $this->sales['dni']->id, $this->sales['varios']->id], $this->saleIds('sort=sale_number&direction=asc'));
    }

    public function test_document_search_by_series_number_name_and_document(): void
    {
        $this->assertSame(['F001-00000057'], $this->documentNumbers('search=F001-57'));
        $this->assertSame(['F001-00000057'], $this->documentNumbers('search=f001'), 'Serie sola, sin distinguir mayúsculas.');
        $this->assertSame(['B001-00000880'], $this->documentNumbers('search=880'), 'Número sin serie.');
        $this->assertSame(['F001-00000057'], $this->documentNumbers('search=CLIENTE+S'), 'Nombre (prefijo).');
        $this->assertSame(['F001-00000057'], $this->documentNumbers('search=SAC'), 'Nombre (contiene, por el cliente registrado).');
        $this->assertSame(['B001-00000880'], $this->documentNumbers('search=4567'), 'Documento (prefijo).');
        $this->assertSame([], $this->documentNumbers('search=Z999'));
    }
}
