<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\PriceList;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\Unit;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SaveProductRequest;
use App\Http\Support\ListQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products) {}

    public function index(Request $request): Response
    {
        $query = ListQuery::from($request, ['code', 'name', 'sale_price'], 'name', filterKeys: ['category', 'status']);

        $products = Product::query()
            ->with(['category.parent:id,name', 'unit:id,sunat_code,symbol', 'images' => fn ($q) => $q->where('is_primary', true)])
            ->when($query->search, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('code', 'like', $query->likePattern())
                ->orWhere('name', 'like', $query->likePattern())
                ->orWhereHas('barcodes', fn (Builder $q) => $q->where('barcode', $query->search))))
            ->when($query->filters['category'] ?? null, fn (Builder $q, string $category) => $q->where(fn (Builder $q) => $q
                ->where('category_id', (int) $category)
                ->orWhereIn('category_id', Category::query()->where('parent_id', (int) $category)->select('id'))))
            ->when(($query->filters['status'] ?? null) === 'activos', fn (Builder $q) => $q->where('is_active', true))
            ->when(($query->filters['status'] ?? null) === 'inactivos', fn (Builder $q) => $q->where('is_active', false))
            ->orderBy($query->sort, $query->direction)
            ->paginate($query->perPage)
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'type' => $p->type,
                'category' => $p->category?->fullName(),
                'unit' => $p->unit->sunat_code,
                'igv_affectation' => $p->igv_affectation->value,
                'sale_price' => $p->sale_price,
                'is_active' => $p->is_active,
                'image' => $p->images->first()?->url(),
            ]);

        return Inertia::render('products/index', [
            'products' => $products,
            'query' => $query->toArray(),
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('products/form', $this->formProps(null));
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $product = $this->products->create($this->user($request), $request->toData(), $request->barcodes(), $request->prices());
        $image = $request->file('image');

        if ($image instanceof UploadedFile) {
            $this->products->addImage($product, $image);
        }

        $this->toast($image instanceof UploadedFile ? 'Producto creado con su imagen.' : 'Producto creado. Puedes agregarle imágenes.');

        return to_route('products.edit', $product->id);
    }

    public function edit(int $product): Response
    {
        return Inertia::render('products/form', $this->formProps(Product::query()->with(['barcodes', 'prices', 'images'])->findOrFail($product)));
    }

    public function update(SaveProductRequest $request, int $product): RedirectResponse
    {
        $this->products->update($this->user($request), Product::query()->findOrFail($product), $request->toData(), $request->barcodes(), $request->prices());
        $this->toast('Producto actualizado.');

        return to_route('products.edit', $product);
    }

    public function toggle(Request $request, int $product): RedirectResponse
    {
        $this->authorizeManage($request);
        $model = Product::query()->findOrFail($product);
        $this->products->setActive($this->user($request), $model, ! $model->is_active);
        $this->toast($model->is_active ? 'Producto activado.' : 'Producto desactivado: ya no aparecerá en el punto de venta.');

        return back();
    }

    public function destroy(Request $request, int $product): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->products->delete($this->user($request), Product::query()->findOrFail($product));
        $this->toast('Producto eliminado.');

        return to_route('products.index');
    }

    public function storeImage(Request $request, int $product): RedirectResponse
    {
        $this->authorizeManage($request);
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000']], [], ['image' => 'imagen']);

        $file = $request->file('image');
        abort_unless($file instanceof UploadedFile, 422);

        $this->products->addImage(Product::query()->findOrFail($product), $file);
        $this->toast('Imagen agregada.');

        return back();
    }

    public function destroyImage(Request $request, int $product, int $image): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->products->removeImage(ProductImage::query()->where('product_id', $product)->findOrFail($image));
        $this->toast('Imagen eliminada.');

        return back();
    }

    public function primaryImage(Request $request, int $product, int $image): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->products->setPrimaryImage(ProductImage::query()->where('product_id', $product)->findOrFail($image));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(?Product $product): array
    {
        return [
            'product' => $product === null ? null : [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'description' => $product->description,
                'type' => $product->type,
                'category_id' => $product->category_id,
                'unit_id' => $product->unit_id,
                'sunat_product_code' => $product->sunat_product_code,
                'igv_affectation' => $product->igv_affectation->value,
                'icbper_applies' => $product->icbper_applies,
                'purchase_price' => $product->purchase_price,
                'sale_price' => $product->sale_price,
                'min_price' => $product->min_price,
                'tracks_stock' => $product->tracks_stock,
                'is_active' => $product->is_active,
                'barcodes' => $product->barcodes->pluck('barcode')->values(),
                'prices' => $product->prices->map(fn ($p) => ['price_list_id' => $p->price_list_id, 'price' => $p->price])->values(),
                'images' => $product->images->map(fn (ProductImage $i) => ['id' => $i->id, 'url' => $i->url(), 'is_primary' => $i->is_primary])->values(),
            ],
            'categories' => $this->categoryOptions(),
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'sunat_code', 'name', 'is_service'])
                ->map(fn (Unit $u) => ['id' => $u->id, 'label' => "{$u->name} ({$u->sunat_code})", 'is_service' => $u->is_service]),
            'priceLists' => PriceList::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'igvAffectations' => IgvAffectation::options(),
            // Tasa vigente de la empresa (sincronizada de la API), nunca fija.
            'igvRate' => (float) app(CompanyContext::class)->companyOrFail()->settingsOrDefault()->igv_rate,
            'maxImages' => ProductService::MAX_IMAGES,
        ];
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function categoryOptions(): array
    {
        return array_values(Category::query()->with('parent:id,name')->where('is_active', true)->get()
            ->map(fn (Category $c) => ['id' => $c->id, 'label' => $c->fullName()])
            ->sortBy('label')->all());
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($request->user()?->can('products.manage'), 403);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
