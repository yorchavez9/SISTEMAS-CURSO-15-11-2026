<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\PriceList;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Unit;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\SystemRole;
use App\Models\User;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakesSunatApi;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use FakesSunatApi;
    use RefreshDatabase;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
        $this->admin = $this->companyUser();
        $this->company = Company::query()->findOrFail($this->admin->default_company_id);
    }

    private function inContext(callable $callback): mixed
    {
        return app(CompanyContext::class)->run($this->company, $callback);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'code' => 'prod-001',
            'name' => 'Laptop Lenovo ThinkPad E14',
            'type' => 'bien',
            'unit_id' => Unit::query()->where('sunat_code', 'NIU')->value('id'),
            'igv_affectation' => '10',
            'sale_price' => '2360.00',
            'purchase_price' => '1800',
            'tracks_stock' => true,
            'barcodes' => ['7750001000011', ' 7750001000011 ', ''],
        ];
    }

    public function test_product_is_created_with_barcodes_and_list_prices()
    {
        $list = $this->inContext(fn () => PriceList::create(['name' => 'Mayorista']));

        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['prices' => [['price_list_id' => $list->id, 'price' => '2200.50']]]))
            ->assertSessionHasNoErrors();

        $this->inContext(function () use ($list) {
            $product = Product::query()->with(['barcodes', 'prices'])->firstOrFail();

            $this->assertSame('PROD-001', $product->code);
            $this->assertSame('2360.000000', $product->sale_price);
            $this->assertSame(IgvAffectation::Taxed, $product->igv_affectation);
            $this->assertSame(['7750001000011'], $product->barcodes->pluck('barcode')->all());
            $this->assertSame('2200.500000', $product->prices->firstWhere('price_list_id', $list->id)?->price);
        });
    }

    public function test_codes_and_barcodes_are_unique_per_company()
    {
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['code' => 'PROD-001', 'barcodes' => []]))
            ->assertSessionHasErrors('code');

        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['code' => 'PROD-002']))
            ->assertSessionHasErrors('barcodes.0');
    }

    public function test_business_rules_on_prices_and_services()
    {
        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['min_price' => '3000']))
            ->assertSessionHasErrors('min_price');

        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload([
                'code' => 'SERV-01', 'type' => 'servicio', 'tracks_stock' => true, 'barcodes' => [],
                'unit_id' => Unit::query()->where('sunat_code', 'ZZ')->value('id'),
            ]))
            ->assertSessionHasErrors('tracks_stock');

        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['igv_affectation' => '11']))
            ->assertSessionHasErrors('igv_affectation');
    }

    public function test_deleting_is_logical_and_frees_the_barcode_but_not_the_code()
    {
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload());
        $product = $this->inContext(fn () => Product::query()->firstOrFail());

        $this->actingAs($this->admin)->delete(route('products.destroy', $product->id))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('products', ['id' => $product->id]);

        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['code' => 'PROD-NEW']))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['code' => 'PROD-001', 'barcodes' => []]))
            ->assertSessionHasErrors('code');
    }

    public function test_images_are_uploaded_and_the_first_one_is_primary()
    {
        Storage::fake('public');
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload());
        $product = $this->inContext(fn () => Product::query()->firstOrFail());

        $this->actingAs($this->admin)
            ->post(route('products.images.store', $product->id), ['image' => UploadedFile::fake()->image('a.jpg', 400, 400)])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)
            ->post(route('products.images.store', $product->id), ['image' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertSessionHasErrors('image');

        $image = $this->inContext(fn () => $product->images()->firstOrFail());
        $this->assertTrue($image->is_primary);
        Storage::disk('public')->assertExists($image->path);
        $this->assertStringContainsString("companies/{$this->company->uuid}/products/{$product->id}/", $image->path);

        $this->actingAs($this->admin)->delete(route('products.images.destroy', [$product->id, $image->id]));
        Storage::disk('public')->assertMissing($image->path);
    }

    public function test_image_is_optional_when_creating_and_shows_in_pos_search()
    {
        Storage::fake('public');

        // Sin imagen: se crea igual.
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();

        // Con imagen: queda como principal y la búsqueda del POS la devuelve.
        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['code' => 'PROD-002', 'barcodes' => [], 'image' => UploadedFile::fake()->image('p.png', 300, 300)]))
            ->assertSessionHasNoErrors();
        // Archivo que no es imagen: rechazado antes de crear el producto.
        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload(['code' => 'PROD-003', 'barcodes' => [], 'image' => UploadedFile::fake()->create('x.exe', 10)]))
            ->assertSessionHasErrors('image');

        [$plain, $withImage] = $this->inContext(fn () => [
            Product::query()->where('code', 'PROD-001')->firstOrFail(),
            Product::query()->where('code', 'PROD-002')->firstOrFail(),
        ]);
        $this->assertSame(0, $this->inContext(fn () => $plain->images()->count()));
        $image = $this->inContext(fn () => $withImage->images()->firstOrFail());
        $this->assertTrue($image->is_primary);
        Storage::disk('public')->assertExists($image->path);
        $this->assertFalse($this->inContext(fn () => Product::query()->where('code', 'PROD-003')->exists()));

        $results = $this->actingAs($this->admin)
            ->getJson(route('catalog.products.search', ['q' => 'PROD']))
            ->assertOk()
            ->json('results');
        $byCode = collect($results)->keyBy('code');
        $this->assertNull($byCode['PROD-001']['image']);
        $this->assertStringContainsString($image->path, (string) $byCode['PROD-002']['image']);
    }

    public function test_seller_can_view_but_not_manage_products()
    {
        $seller = $this->companyUser(SystemRole::Seller, $this->company);

        $this->actingAs($seller)->get(route('products.index'))->assertOk();
        $this->actingAs($seller)->get(route('products.create'))->assertForbidden();
        $this->actingAs($seller)->post(route('products.store'), $this->payload())->assertForbidden();
    }

    public function test_foreign_categories_price_lists_and_products_are_rejected()
    {
        $other = $this->companyUser();
        $otherCompany = Company::query()->findOrFail($other->default_company_id);
        [$category, $list, $product] = app(CompanyContext::class)->run($otherCompany, fn () => [
            Category::create(['name' => 'Ajena']),
            PriceList::create(['name' => 'Ajena']),
            Product::create([
                'code' => 'X', 'name' => 'Ajeno', 'unit_id' => Unit::query()->value('id'),
                'igv_affectation' => IgvAffectation::Taxed, 'sale_price' => 1,
            ]),
        ]);

        $this->actingAs($this->admin)
            ->post(route('products.store'), $this->payload([
                'category_id' => $category->id,
                'prices' => [['price_list_id' => $list->id, 'price' => '1']],
            ]))
            ->assertSessionHasErrors(['category_id', 'prices.0.price_list_id']);

        $this->actingAs($this->admin)->get(route('products.edit', $product->id))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('products.destroy', $product->id))->assertNotFound();
    }

    public function test_categories_allow_a_single_sublevel()
    {
        $this->actingAs($this->admin)->post(route('categories.store'), ['name' => 'Tecnología'])->assertSessionHasNoErrors();
        $root = $this->inContext(fn () => Category::query()->firstOrFail());

        $this->actingAs($this->admin)->post(route('categories.store'), ['name' => 'Laptops', 'parent_id' => $root->id])->assertSessionHasNoErrors();
        $child = $this->inContext(fn () => Category::query()->where('name', 'Laptops')->firstOrFail());

        $this->actingAs($this->admin)
            ->post(route('categories.store'), ['name' => 'Gamer', 'parent_id' => $child->id])
            ->assertSessionHasErrors('parent_id');

        $this->actingAs($this->admin)
            ->delete(route('categories.destroy', $root->id))
            ->assertSessionHasErrors('category');
    }

    public function test_sunat_code_search_uses_the_api_catalog()
    {
        $this->connectIntegration($this->company);
        Http::fake([$this->apiBase.'/catalogos/producto-sunat*' => Http::response($this->ok([
            ['codigo' => '43211503', 'descripcion' => 'Computadores portátiles'],
            ['codigo' => 'INVALIDO', 'descripcion' => 'Se descarta'],
        ]))]);

        $this->actingAs($this->admin)
            ->getJson(route('catalog.sunat-codes', ['q' => 'portátil']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.code', '43211503');
    }
}
