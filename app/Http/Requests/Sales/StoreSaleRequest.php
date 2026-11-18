<?php

namespace App\Http\Requests\Sales;

use App\Domain\Company\Support\CompanyContext;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\PaymentCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Venta desde el POS. Solo se aceptan cantidades, precios, descuentos y
 * pagos: los importes tributarios los recalcula ConfirmSaleAction.
 */
class StoreSaleRequest extends FormRequest
{
    private const MONEY = ['numeric', 'min:0', 'max:99999999', 'decimal:0,2'];

    public function authorize(): bool
    {
        return $this->user()?->can('sales.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $credit = $this->input('payment_condition') === PaymentCondition::Credit->value;

        return [
            'idempotency_key' => ['required', 'uuid'],
            'document_kind' => ['required', Rule::enum(DocumentKind::class)],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'payment_condition' => ['required', Rule::enum(PaymentCondition::class)],
            'price_list_id' => ['nullable', 'integer', Rule::exists('price_lists', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'global_discount' => ['nullable', ...self::MONEY],
            'notes' => ['nullable', 'string', 'max:500'],
            'send_mode' => ['nullable', Rule::in(['automatico', 'manual', 'resumen'])],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999', 'decimal:0,4'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,6'],
            'items.*.discount' => ['nullable', ...self::MONEY],
            'payments' => [$credit ? 'nullable' : 'required', 'array', 'max:10'],
            'payments.*.payment_method_id' => ['required', 'integer'],
            'payments.*.amount' => ['required', ...self::MONEY],
            'payments.*.received_amount' => ['nullable', ...self::MONEY],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'installments' => [$credit ? 'required' : 'prohibited', 'array', 'max:36'],
            'installments.*.due_date' => ['required', 'date_format:Y-m-d'],
            'installments.*.amount' => ['required', ...self::MONEY],
        ];
    }

    /**
     * @return array{
     *     idempotency_key: string,
     *     document_kind: DocumentKind,
     *     customer_id: int,
     *     payment_condition: PaymentCondition,
     *     price_list_id: int|null,
     *     global_discount: string,
     *     notes: string|null,
     *     items: list<array{product_id: int, quantity: string, unit_price: string|null, discount: string|null}>,
     *     payments: list<array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}>,
     *     installments: list<array{due_date: string, amount: string}>,
     * }
     */
    public function toData(): array
    {
        return [
            'idempotency_key' => mb_strtolower($this->string('idempotency_key')->toString()),
            'document_kind' => DocumentKind::from($this->string('document_kind')->toString()),
            'customer_id' => $this->integer('customer_id'),
            'payment_condition' => PaymentCondition::from($this->string('payment_condition')->toString()),
            'price_list_id' => $this->filled('price_list_id') ? $this->integer('price_list_id') : null,
            'global_discount' => $this->decimal($this->input('global_discount')) ?? '0',
            'notes' => $this->filled('notes') ? $this->string('notes')->trim()->toString() : null,
            'send_mode' => $this->filled('send_mode') ? $this->string('send_mode')->toString() : null,
            'items' => array_map(fn (array $i) => [
                'product_id' => (int) $i['product_id'],
                'quantity' => (string) $this->decimal($i['quantity']),
                'unit_price' => $this->decimal($i['unit_price'] ?? null),
                'discount' => $this->decimal($i['discount'] ?? null),
            ], $this->rows('items')),
            'payments' => array_map(fn (array $p) => [
                'payment_method_id' => (int) $p['payment_method_id'],
                'amount' => (string) $this->decimal($p['amount']),
                'received_amount' => $this->decimal($p['received_amount'] ?? null),
                'reference' => isset($p['reference']) && trim((string) $p['reference']) !== '' ? trim((string) $p['reference']) : null,
            ], $this->rows('payments')),
            'installments' => array_map(fn (array $q) => [
                'due_date' => (string) $q['due_date'],
                'amount' => (string) $this->decimal($q['amount']),
            ], $this->rows('installments')),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $key): array
    {
        $rows = $this->validated($key, []);

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * Número validado como texto decimal (sin pasar por float).
     */
    private function decimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? trim((string) $value) : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'document_kind' => 'comprobante', 'customer_id' => 'cliente', 'payment_condition' => 'condición de pago',
            'price_list_id' => 'lista de precios', 'global_discount' => 'descuento global', 'notes' => 'observaciones',
            'items' => 'productos', 'items.*.quantity' => 'cantidad', 'items.*.unit_price' => 'precio', 'items.*.discount' => 'descuento',
            'payments' => 'pagos', 'payments.*.amount' => 'monto', 'payments.*.received_amount' => 'monto recibido', 'payments.*.reference' => 'referencia',
            'installments' => 'cuotas', 'installments.*.due_date' => 'vencimiento', 'installments.*.amount' => 'monto de la cuota',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un producto.',
            'payments.required' => 'Registra el pago.',
            'installments.required' => 'Agrega las cuotas del crédito.',
            'installments.prohibited' => 'Las cuotas solo aplican a ventas al crédito.',
        ];
    }
}
