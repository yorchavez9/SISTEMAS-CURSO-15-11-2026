<?php

namespace App\Http\Requests\Inventory;

use App\Domain\Company\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.transfer') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $warehouse = Rule::exists('warehouses', 'id')->where('company_id', $companyId)->where('is_active', true)->whereNull('deleted_at');

        return [
            'from_warehouse_id' => ['required', 'integer', $warehouse],
            'to_warehouse_id' => ['required', 'integer', 'different:from_warehouse_id', $warehouse],
            'notes' => ['nullable', 'string', 'max:500'],
            'send_now' => ['boolean'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct',
                Rule::exists('products', 'id')->where('company_id', $companyId)->where('tracks_stock', true)->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,4'],
        ];
    }

    /**
     * @return list<array{product_id: int, quantity: string}>
     */
    public function items(): array
    {
        $items = $this->validated('items', []);

        return array_values(array_map(fn (array $item) => [
            'product_id' => (int) $item['product_id'],
            'quantity' => number_format((float) $item['quantity'], 4, '.', ''),
        ], is_array($items) ? array_filter($items, 'is_array') : []));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'from_warehouse_id' => 'almacén de origen', 'to_warehouse_id' => 'almacén de destino', 'notes' => 'observaciones',
            'items' => 'productos', 'items.*.product_id' => 'producto', 'items.*.quantity' => 'cantidad',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_warehouse_id.different' => 'El almacén de destino debe ser distinto del de origen.',
            'items.required' => 'Agrega al menos un producto.',
            'items.*.product_id.distinct' => 'El producto está repetido.',
        ];
    }
}
