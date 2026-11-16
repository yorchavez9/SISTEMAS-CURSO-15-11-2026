<?php

namespace App\Http\Requests\Configuration;

use App\Domain\Company\Support\CompanyContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.company.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $split = fn (mixed $value): array => array_values(array_filter(array_map(
            'trim',
            preg_split('/[,\n]/', is_string($value) ? $value : '') ?: [],
        )));

        $this->merge([
            'phones' => $split($this->input('phones')),
            'emails' => $split($this->input('emails')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $production = $this->input('sunat_environment') === 'production'
            && app(CompanyContext::class)->companyOrFail()->settingsOrDefault()->sunat_environment !== 'production';

        return [
            'business_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'fiscal_address' => ['required', 'string', 'max:255'],
            'ubigeo' => ['required', 'digits:6'],
            'department' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'phones' => ['array', 'max:5'],
            'phones.*' => ['string', 'max:30'],
            'emails' => ['array', 'max:5'],
            'emails.*' => ['email', 'max:255'],
            // Valores válidos según la carpeta 02 de la colección.
            'tax_regime' => ['required', Rule::in(['general', 'rer', 'mype', 'rus'])],
            'nrus_category' => ['nullable', 'required_if:tax_regime,rus', Rule::in(['1', '2'])],
            'thanks_message' => ['nullable', 'string', 'max:255'],
            'sunat_environment' => ['required', Rule::in(['beta', 'production'])],
            // Pasar a producción emite comprobantes con valor legal: se confirma.
            'confirm_environment' => [$production ? 'accepted' : 'nullable'],
            // Avanzado: ignora el régimen y fuerza la tasa (colección 02).
            'igv_rate_override' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            // Credenciales GRE (guías de remisión): se envían juntas y no se guardan.
            'gre_client_id' => ['nullable', 'required_with:gre_client_secret', 'string', 'max:150'],
            'gre_client_secret' => ['nullable', 'required_with:gre_client_id', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{business_name: string, trade_name: string|null, fiscal_address: string, ubigeo: string, department: string, province: string, district: string, phones: list<string>, emails: list<string>, tax_regime: string, nrus_category: string|null, thanks_message: string|null, sunat_environment: string, igv_rate_override: string|null, gre_client_id: string|null, gre_client_secret: string|null}
     */
    public function toData(): array
    {
        $list = function (string $key): array {
            $value = $this->validated($key, []);

            return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
        };

        return [
            'business_name' => mb_strtoupper($this->string('business_name')->trim()->toString()),
            'trade_name' => $this->filled('trade_name') ? $this->string('trade_name')->trim()->toString() : null,
            'fiscal_address' => mb_strtoupper($this->string('fiscal_address')->trim()->toString()),
            'ubigeo' => $this->string('ubigeo')->toString(),
            'department' => mb_strtoupper($this->string('department')->trim()->toString()),
            'province' => mb_strtoupper($this->string('province')->trim()->toString()),
            'district' => mb_strtoupper($this->string('district')->trim()->toString()),
            'phones' => $list('phones'),
            'emails' => $list('emails'),
            'tax_regime' => $this->string('tax_regime')->toString(),
            'nrus_category' => $this->filled('nrus_category') ? $this->string('nrus_category')->toString() : null,
            'thanks_message' => $this->filled('thanks_message') ? $this->string('thanks_message')->trim()->toString() : null,
            'sunat_environment' => $this->string('sunat_environment')->toString(),
            'igv_rate_override' => $this->filled('igv_rate_override') ? (string) BigDecimal::of($this->string('igv_rate_override')->toString())->toScale(2, RoundingMode::HalfUp) : null,
            'gre_client_id' => $this->filled('gre_client_id') ? $this->string('gre_client_id')->trim()->toString() : null,
            'gre_client_secret' => $this->filled('gre_client_secret') ? $this->string('gre_client_secret')->toString() : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'business_name' => 'razón social', 'thanks_message' => 'mensaje de agradecimiento', 'sunat_environment' => 'entorno',
            'confirm_environment' => 'confirmación del paso a producción', 'igv_rate_override' => 'tasa de IGV forzada',
            'gre_client_id' => 'client_id de GRE', 'gre_client_secret' => 'client_secret de GRE',
            'trade_name' => 'nombre comercial', 'fiscal_address' => 'dirección fiscal', 'ubigeo' => 'ubigeo',
            'department' => 'departamento', 'province' => 'provincia', 'district' => 'distrito',
            'phones.*' => 'teléfono', 'emails.*' => 'correo', 'tax_regime' => 'régimen tributario',
            'nrus_category' => 'categoría del Nuevo RUS',
        ];
    }
}
