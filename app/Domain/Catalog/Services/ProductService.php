<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Models\ProductStock;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Maestro de productos (docs/analisis/04 §5.2). El stock y el kardex se
 * agregan en la Fase 6; la baja es lógica para conservar el historial.
 */
class ProductService
{
    public const MAX_IMAGES = 6;

    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $barcodes
     * @param  array<int, string>  $prices  price_list_id => precio
     */
    public function create(User $user, array $data, array $barcodes, array $prices): Product
    {
        return DB::transaction(function () use ($user, $data, $barcodes, $prices): Product {
            $product = Product::create($data);
            $this->syncBarcodes($product, $barcodes);
            $this->syncPrices($product, $prices);

            activity('productos')->performedOn($product)->causedBy($user)->event('created')
                ->withProperties(['codigo' => $product->code, 'precio' => $product->sale_price])
                ->log('Producto creado');

            return $product;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $barcodes
     * @param  array<int, string>  $prices
     */
    public function update(User $user, Product $product, array $data, array $barcodes, array $prices): Product
    {
        if ($product->tracks_stock && ($data['tracks_stock'] ?? true) === false && $this->hasStock($product)) {
            throw ValidationException::withMessages(['tracks_stock' => 'No se puede dejar de controlar el stock de un producto con existencias.']);
        }

        return DB::transaction(function () use ($user, $product, $data, $barcodes, $prices): Product {
            $before = $product->only(['sale_price', 'purchase_price', 'igv_affectation']);
            $product->update($data);
            $this->syncBarcodes($product, $barcodes);
            $this->syncPrices($product, $prices);

            activity('productos')->performedOn($product)->causedBy($user)->event('updated')
                ->withProperties(['antes' => $before, 'despues' => $product->only(array_keys($before))])
                ->log('Producto actualizado');

            return $product;
        });
    }

    public function setActive(User $user, Product $product, bool $active): void
    {
        $product->update(['is_active' => $active]);

        activity('productos')->performedOn($product)->causedBy($user)->event('updated')
            ->log($active ? 'Producto activado' : 'Producto desactivado');
    }

    /**
     * Baja lógica. Desde la Fase 6/7 se bloqueará si el producto tiene
     * stock o movimientos (entonces solo podrá desactivarse).
     */
    public function delete(User $user, Product $product): void
    {
        if ($this->hasStock($product)) {
            throw ValidationException::withMessages(['product' => 'El producto tiene stock. Ajústalo a cero o desactívalo en lugar de eliminarlo.']);
        }

        DB::transaction(function () use ($user, $product): void {
            activity('productos')->performedOn($product)->causedBy($user)->event('deleted')
                ->withProperties(['codigo' => $product->code, 'nombre' => $product->name])
                ->log('Producto eliminado');

            // Libera los códigos de barras para que puedan reutilizarse.
            $product->barcodes()->delete();
            $product->delete();
        });
    }

    public function addImage(Product $product, UploadedFile $file): ProductImage
    {
        if ($product->images()->count() >= self::MAX_IMAGES) {
            throw ValidationException::withMessages(['image' => 'Se permiten hasta '.self::MAX_IMAGES.' imágenes por producto.']);
        }

        $company = $this->context->companyOrFail();
        $path = $file->store("companies/{$company->uuid}/products/{$product->id}", 'public');

        if ($path === false) {
            throw ValidationException::withMessages(['image' => 'No se pudo guardar la imagen.']);
        }

        return $product->images()->create([
            'path' => $path,
            'is_primary' => ! $product->images()->exists(),
            'sort' => (int) $product->images()->max('sort') + 1,
        ]);
    }

    public function removeImage(ProductImage $image): void
    {
        DB::transaction(function () use ($image): void {
            $wasPrimary = $image->is_primary;
            $productId = $image->product_id;
            $image->delete();
            Storage::disk('public')->delete($image->path);

            if ($wasPrimary) {
                ProductImage::query()->where('product_id', $productId)->orderBy('sort')->first()?->update(['is_primary' => true]);
            }
        });
    }

    public function setPrimaryImage(ProductImage $image): void
    {
        DB::transaction(function () use ($image): void {
            ProductImage::query()->where('product_id', $image->product_id)->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);
        });
    }

    private function hasStock(Product $product): bool
    {
        return ProductStock::query()->where('product_id', $product->id)->where('quantity', '!=', 0)->exists();
    }

    /**
     * @param  list<string>  $barcodes
     */
    private function syncBarcodes(Product $product, array $barcodes): void
    {
        $product->barcodes()->whereNotIn('barcode', $barcodes)->delete();
        $existing = $product->barcodes()->pluck('barcode')->all();

        foreach (array_diff($barcodes, $existing) as $barcode) {
            $product->barcodes()->create(['barcode' => $barcode]);
        }
    }

    /**
     * @param  array<int, string>  $prices
     */
    private function syncPrices(Product $product, array $prices): void
    {
        $product->prices()->whereNotIn('price_list_id', array_keys($prices))->delete();

        foreach ($prices as $priceListId => $price) {
            $product->prices()->updateOrCreate(['price_list_id' => $priceListId], ['price' => $price]);
        }
    }
}
