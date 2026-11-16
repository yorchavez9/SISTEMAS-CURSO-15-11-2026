<?php

namespace Database\Seeders;

use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\PriceList;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Unit;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Services\CustomerService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Catálogo y clientes de demostración para la empresa demo (RUC
 * 20131312955). Idempotente. Solo desarrollo.
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoCatalogSeeder no se ejecuta en producción.');
        }

        $this->call(UnitSeeder::class);
        $company = Company::query()->where('ruc', '20131312955')->first();

        if ($company === null) {
            return;
        }

        app(CompanyContext::class)->run($company, function (): void {
            app(CustomerService::class)->finalConsumer();

            $tech = Category::query()->firstOrCreate(['name' => 'Tecnología', 'parent_id' => null]);
            $laptops = Category::query()->firstOrCreate(['name' => 'Laptops', 'parent_id' => $tech->id]);
            $accessories = Category::query()->firstOrCreate(['name' => 'Accesorios', 'parent_id' => $tech->id]);
            $services = Category::query()->firstOrCreate(['name' => 'Servicios', 'parent_id' => null]);
            $wholesale = PriceList::query()->firstOrCreate(['name' => 'Mayorista']);

            $niu = Unit::query()->where('sunat_code', 'NIU')->value('id');
            $zz = Unit::query()->where('sunat_code', 'ZZ')->value('id');

            $products = [
                ['LAP-001', 'Laptop Lenovo ThinkPad E14', $laptops->id, $niu, 'bien', '2360.00', '1800.00', '43211503', '2250.00'],
                ['ACC-001', 'Mouse inalámbrico Logitech M185', $accessories->id, $niu, 'bien', '59.00', '35.00', '43211708', '52.00'],
                ['ACC-002', 'Bolsa plástica', $accessories->id, $niu, 'bien', '0.50', '0.10', '24111503', null],
                ['SRV-001', 'Mantenimiento preventivo de PC', $services->id, $zz, 'servicio', '120.00', '0', '81112300', null],
            ];

            foreach ($products as [$code, $name, $category, $unit, $type, $price, $cost, $sunat, $wholesalePrice]) {
                $product = Product::query()->firstOrCreate(['code' => $code], [
                    'name' => $name,
                    'category_id' => $category,
                    'unit_id' => $unit,
                    'type' => $type,
                    'sale_price' => $price,
                    'purchase_price' => $cost,
                    'sunat_product_code' => $sunat,
                    'igv_affectation' => IgvAffectation::Taxed,
                    'icbper_applies' => $code === 'ACC-002',
                    'tracks_stock' => $type === 'bien',
                ]);

                if ($wholesalePrice !== null) {
                    $product->prices()->firstOrCreate(['price_list_id' => $wholesale->id], ['price' => $wholesalePrice]);
                }
            }

            foreach ([
                [IdentityDocumentType::Ruc, '20100070970', 'DISTRIBUIDORA DEMO DEL PERU S.A.C.', 'AV. INDUSTRIAL 456, ATE', $wholesale->id],
                [IdentityDocumentType::Dni, '45678912', 'ANA MARÍA QUISPE ROJAS', null, null],
            ] as [$type, $number, $name, $address, $priceList]) {
                $customer = Customer::query()->firstOrCreate(
                    ['document_type' => $type, 'document_number' => $number],
                    ['name' => $name, 'price_list_id' => $priceList, 'source' => 'manual'],
                );

                if ($address !== null && ! $customer->addresses()->exists()) {
                    $customer->addresses()->create(['address' => $address, 'is_fiscal' => true]);
                }
            }
        });
    }
}
