<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Catalog\Models\Category;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Categorías con un nivel de subcategorías. */
class CategoryController extends Controller
{
    public function index(): Response
    {
        $categories = Category::query()->withCount('products')->orderBy('name')->get();
        $roots = $categories->whereNull('parent_id');

        return Inertia::render('categories/index', [
            'categories' => $roots->map(fn (Category $root) => [
                'id' => $root->id,
                'name' => $root->name,
                'is_active' => $root->is_active,
                'products_count' => (int) $root->getAttribute('products_count'),
                'children' => $categories->where('parent_id', $root->id)->map(fn (Category $child) => [
                    'id' => $child->id,
                    'parent_id' => $child->parent_id,
                    'name' => $child->name,
                    'is_active' => $child->is_active,
                    'products_count' => (int) $child->getAttribute('products_count'),
                ])->values(),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $category = Category::create($data);

        activity('productos')->performedOn($category)->causedBy($request->user())->event('created')->log("Categoría creada: {$category->name}");
        $this->toast('Categoría creada.');

        return back();
    }

    public function update(Request $request, int $category): RedirectResponse
    {
        $model = Category::query()->findOrFail($category);
        $data = $this->validated($request, $model);

        if ($data['parent_id'] !== null && $model->children()->exists()) {
            throw ValidationException::withMessages(['parent_id' => 'Una categoría con subcategorías no puede convertirse en subcategoría.']);
        }

        $model->update($data);
        $this->toast('Categoría actualizada.');

        return back();
    }

    public function destroy(Request $request, int $category): RedirectResponse
    {
        abort_unless($request->user()?->can('products.manage'), 403);
        $model = Category::query()->withCount(['products', 'children'])->findOrFail($category);

        if ((int) $model->getAttribute('products_count') > 0 || (int) $model->getAttribute('children_count') > 0) {
            throw ValidationException::withMessages(['category' => 'La categoría tiene productos o subcategorías. Muévelos o desactívala.']);
        }

        $model->delete();
        $this->toast('Categoría eliminada.');

        return back();
    }

    /**
     * @return array{name: string, parent_id: int|null, is_active: bool}
     */
    private function validated(Request $request, ?Category $category): array
    {
        abort_unless($request->user()?->can('products.manage'), 403);
        $companyId = app(CompanyContext::class)->id();
        $parentId = $request->filled('parent_id') ? $request->integer('parent_id') : null;

        $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('categories', 'name')->where('company_id', $companyId)->whereNull('deleted_at')
                    ->where(fn ($q) => $parentId === null ? $q->whereNull('parent_id') : $q->where('parent_id', $parentId))
                    ->ignore($category?->id)],
            // Solo un nivel: el padre debe ser una categoría raíz y distinta de sí misma.
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', $companyId)->whereNull('parent_id')->whereNull('deleted_at'),
                Rule::notIn(array_filter([$category?->id]))],
            'is_active' => ['boolean'],
        ], ['name.unique' => 'Ya existe una categoría con ese nombre en el mismo nivel.'], ['name' => 'nombre', 'parent_id' => 'categoría padre']);

        return [
            'name' => $request->string('name')->trim()->toString(),
            'parent_id' => $parentId,
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
