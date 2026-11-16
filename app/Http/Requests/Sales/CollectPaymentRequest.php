<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

class CollectPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sales.collect') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_method_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
            'received_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}
     */
    public function toData(): array
    {
        return [
            'payment_method_id' => $this->integer('payment_method_id'),
            'amount' => trim((string) $this->validated('amount')),
            'received_amount' => $this->filled('received_amount') ? trim((string) $this->validated('received_amount')) : null,
            'reference' => $this->filled('reference') ? $this->string('reference')->trim()->toString() : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['payment_method_id' => 'medio de pago', 'amount' => 'monto', 'received_amount' => 'monto recibido', 'reference' => 'referencia'];
    }
}
