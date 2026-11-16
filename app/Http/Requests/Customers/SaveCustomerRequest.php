<?php

namespace App\Http\Requests\Customers;

use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Rules\IdentityDocumentNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta (POST) y edición (PUT) de clientes. En edición el documento no se
 * cambia: identifica al cliente en los comprobantes emitidos.
 */
class SaveCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('customers.manage') ?? false;
    }

    public function creating(): bool
    {
        return $this->isMethod('post');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'document_number' => mb_strtoupper(preg_replace('/\s+/', '', (string) $this->input('document_number')) ?? ''),
            'name' => mb_strtoupper(trim((string) $this->input('name'))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $type = IdentityDocumentType::tryFrom((string) $this->input('document_type'));

        return [
            'document_type' => $this->creating() ? ['required', Rule::enum(IdentityDocumentType::class)] : ['prohibited'],
            'document_number' => $this->creating() ? ['required', 'string', 'max:15', new IdentityDocumentNumber($type)] : ['prohibited'],
            'name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'price_list_id' => ['nullable', 'integer', Rule::exists('price_lists', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'source' => ['nullable', Rule::in(['manual', 'consulta_api'])],
            'taxpayer_status' => ['nullable', 'string', 'max:50'],
            'taxpayer_condition' => ['nullable', 'string', 'max:50'],
            'addresses' => ['array', 'max:10'],
            'addresses.*.address' => ['required', 'string', 'max:255'],
            'addresses.*.ubigeo' => ['nullable', 'digits:6'],
            'addresses.*.is_fiscal' => ['boolean'],
        ];
    }

    /**
     * @return array{name: string, trade_name: string|null, email: string|null, phone: string|null, price_list_id: int|null, credit_limit: string|null, credit_days: int|null}
     */
    public function toData(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'trade_name' => $this->nullableString('trade_name'),
            'email' => $this->filled('email') ? mb_strtolower($this->string('email')->trim()->toString()) : null,
            'phone' => $this->nullableString('phone'),
            'price_list_id' => $this->filled('price_list_id') ? $this->integer('price_list_id') : null,
            'credit_limit' => $this->filled('credit_limit') ? number_format((float) $this->input('credit_limit'), 2, '.', '') : null,
            'credit_days' => $this->filled('credit_days') ? $this->integer('credit_days') : null,
        ];
    }

    /**
     * @return array{document_type: IdentityDocumentType, document_number: string, name: string, trade_name: string|null, email: string|null, phone: string|null, price_list_id: int|null, credit_limit: string|null, credit_days: int|null, taxpayer_status: string|null, taxpayer_condition: string|null, source: string}
     */
    public function toCreateData(): array
    {
        return [
            'document_type' => IdentityDocumentType::from($this->string('document_type')->toString()),
            'document_number' => $this->string('document_number')->toString(),
            'taxpayer_status' => $this->nullableString('taxpayer_status'),
            'taxpayer_condition' => $this->nullableString('taxpayer_condition'),
            'source' => $this->input('source') === 'consulta_api' ? 'consulta_api' : 'manual',
        ] + $this->toData();
    }

    /**
     * @return list<array{address: string, ubigeo: string|null, is_fiscal: bool}>
     */
    public function addresses(): array
    {
        $addresses = $this->validated('addresses', []);

        return array_values(array_map(fn (array $a) => [
            'address' => mb_strtoupper(trim((string) $a['address'])),
            'ubigeo' => isset($a['ubigeo']) && $a['ubigeo'] !== '' ? (string) $a['ubigeo'] : null,
            'is_fiscal' => (bool) ($a['is_fiscal'] ?? false),
        ], is_array($addresses) ? array_filter($addresses, 'is_array') : []));
    }

    private function nullableString(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->trim()->toString() : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'document_type' => 'tipo de documento', 'document_number' => 'número de documento', 'name' => 'nombre o razón social',
            'trade_name' => 'nombre comercial', 'email' => 'correo', 'phone' => 'teléfono', 'price_list_id' => 'lista de precios',
            'credit_limit' => 'límite de crédito', 'credit_days' => 'días de crédito',
            'addresses.*.address' => 'dirección', 'addresses.*.ubigeo' => 'ubigeo',
        ];
    }
}
