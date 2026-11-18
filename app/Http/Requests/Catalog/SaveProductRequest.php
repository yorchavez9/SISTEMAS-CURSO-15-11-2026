<?php

namespace App\Http\Requests\Catalog;

use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $barcodes = $this->input('barcodes');

        $this->merge([
            'code' => mb_strtoupper(trim((string) $this->input('code'))),
            'barcodes' => is_array($barcodes)
                ? array_values(array_unique(array_filter(array_map(fn ($b) => trim((string) $b), $barcodes))))
                : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $productId = $this->route('product');

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9._\/-]+$/',
                // Incluye eliminados: el código queda reservado para la trazabilidad.
                Rule::unique('products', 'code')->where('company_id', $companyId)->ignore($productId)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', Rule::in(['bien', 'servicio'])],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'sunat_product_code' => ['nullable', 'digits:8'],
            'igv_affectation' => ['required', Rule::enum(IgvAffectation::class)],
            'icbper_applies' => ['boolean'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,6'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:99999999', 'decimal:0,6'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,6', 'lte:sale_price'],
            'tracks_stock' => ['boolean'],
            // Imagen opcional al crear (al editar se gestionan aparte).
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'barcodes' => ['array', 'max:10'],
            'barcodes.*' => ['string', 'max:50', 'regex:/^[A-Za-z0-9-]+$/',
                Rule::unique('product_barcodes', 'barcode')->where('company_id', $companyId)
                    ->when($productId !== null, fn ($rule) => $rule->whereNot('product_id', $productId))],
            'prices' => ['array'],
            'prices.*.price_list_id' => ['required', 'integer', 'distinct', Rule::exists('price_lists', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'prices.*.price' => ['required', 'numeric', 'min:0', 'max:99999999', 'decimal:0,6'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('type') === 'servicio' && $this->boolean('tracks_stock')) {
                $validator->errors()->add('tracks_stock', 'Un servicio no controla stock.');
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function toData(): array
    {
        $decimal = fn (string $key): ?string => $this->filled($key) ? number_format((float) $this->input($key), 6, '.', '') : null;

        return [
            'code' => $this->string('code')->toString(),
            'name' => $this->string('name')->trim()->toString(),
            'description' => $this->filled('description') ? $this->string('description')->trim()->toString() : null,
            'type' => $this->string('type')->toString(),
            'category_id' => $this->filled('category_id') ? $this->integer('category_id') : null,
            'unit_id' => $this->integer('unit_id'),
            'sunat_product_code' => $this->filled('sunat_product_code') ? $this->string('sunat_product_code')->toString() : null,
            'igv_affectation' => IgvAffectation::from($this->string('igv_affectation')->toString()),
            'icbper_applies' => $this->boolean('icbper_applies'),
            'purchase_price' => $decimal('purchase_price') ?? '0.000000',
            'sale_price' => $decimal('sale_price'),
            'min_price' => $decimal('min_price'),
            'tracks_stock' => $this->string('type')->toString() === 'bien' && $this->boolean('tracks_stock'),
        ];
    }

    /**
     * @return list<string>
     */
    public function barcodes(): array
    {
        $barcodes = $this->validated('barcodes', []);

        return is_array($barcodes) ? array_values(array_filter($barcodes, 'is_string')) : [];
    }

    /**
     * @return array<int, string>
     */
    public function prices(): array
    {
        $prices = [];

        foreach ((array) $this->validated('prices', []) as $row) {
            if (is_array($row)) {
                $prices[(int) $row['price_list_id']] = number_format((float) $row['price'], 6, '.', '');
            }
        }

        return $prices;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'image' => 'imagen',
            'code' => 'código', 'name' => 'nombre', 'description' => 'descripción', 'type' => 'tipo',
            'category_id' => 'categoría', 'unit_id' => 'unidad de medida', 'sunat_product_code' => 'código SUNAT',
            'igv_affectation' => 'afectación del IGV', 'purchase_price' => 'precio de compra', 'sale_price' => 'precio de venta',
            'min_price' => 'precio mínimo', 'barcodes.*' => 'código de barras', 'prices.*.price' => 'precio de la lista',
            'prices.*.price_list_id' => 'lista de precios',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'Ya existe un producto con este código (puede estar eliminado).',
            'code.regex' => 'El código solo admite letras, números, punto, guion y barra.',
            'barcodes.*.unique' => 'El código de barras :input ya está asignado a otro producto.',
            'min_price.lte' => 'El precio mínimo no puede ser mayor que el precio de venta.',
        ];
    }
}
