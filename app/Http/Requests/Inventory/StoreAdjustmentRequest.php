<?php

namespace App\Http\Requests\Inventory;

use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Enums\AdjustmentKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.adjust') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $kind = AdjustmentKind::tryFrom((string) $this->input('kind'));

        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('company_id', $companyId)->where('is_active', true)->whereNull('deleted_at')],
            'kind' => ['required', Rule::enum(AdjustmentKind::class)],
            'reason' => ['required', Rule::in($kind !== null ? array_keys($kind->reasons()) : [])],
            'notes' => ['nullable', 'string', 'max:500'],
            'approve_now' => ['boolean'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct',
                Rule::exists('products', 'id')->where('company_id', $companyId)->where('tracks_stock', true)->whereNull('deleted_at')],
            // En conteos se admite 0 (el producto no está físicamente).
            'items.*.quantity' => ['required', 'numeric', $kind === AdjustmentKind::Count ? 'min:0' : 'gt:0', 'max:99999999', 'decimal:0,4'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,6'],
        ];
    }

    /**
     * @return list<array{product_id: int, quantity: string, unit_cost: string|null}>
     */
    public function items(): array
    {
        $items = $this->validated('items', []);
        $isEntryOrCount = $this->input('kind') !== AdjustmentKind::Exit->value;

        return array_values(array_map(fn (array $item) => [
            'product_id' => (int) $item['product_id'],
            'quantity' => number_format((float) $item['quantity'], 4, '.', ''),
            'unit_cost' => $isEntryOrCount && isset($item['unit_cost']) && $item['unit_cost'] !== ''
                ? number_format((float) $item['unit_cost'], 6, '.', '')
                : null,
        ], is_array($items) ? array_filter($items, 'is_array') : []));
    }

    public function wantsApproval(): bool
    {
        return $this->boolean('approve_now') && ($this->user()?->can('inventory.approve') ?? false);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'warehouse_id' => 'almacén', 'kind' => 'tipo', 'reason' => 'motivo', 'notes' => 'observaciones',
            'items' => 'productos', 'items.*.product_id' => 'producto', 'items.*.quantity' => 'cantidad', 'items.*.unit_cost' => 'costo unitario',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un producto.',
            'items.*.product_id.distinct' => 'El producto está repetido.',
            'items.*.product_id.exists' => 'El producto no existe o no controla stock.',
        ];
    }
}
