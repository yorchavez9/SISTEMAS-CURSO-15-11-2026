<?php

namespace App\Http\Requests\Company;

use App\Rules\Ruc;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'ruc' => preg_replace('/\D/', '', (string) $this->input('ruc')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ruc' => ['required', 'string', new Ruc, Rule::unique('companies', 'ruc')],
            'business_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{ruc: string, business_name: string, trade_name: string|null}
     */
    public function toData(): array
    {
        return [
            'ruc' => $this->string('ruc')->toString(),
            'business_name' => $this->string('business_name')->toString(),
            'trade_name' => $this->filled('trade_name') ? $this->string('trade_name')->toString() : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ruc' => 'RUC',
            'business_name' => 'razón social',
            'trade_name' => 'nombre comercial',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ruc.unique' => 'Ya existe una empresa registrada con este RUC.',
        ];
    }
}
