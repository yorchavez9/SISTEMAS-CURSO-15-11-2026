<?php

namespace App\Domain\Company\Settings;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\CompanySetting;
use App\Domain\Company\Support\CompanyContext;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;
use InvalidArgumentException;

/**
 * Lectura y escritura de las preferencias de operación (PreferenceCatalog).
 * Sin argumento de empresa usa la del contexto. Los valores se cachean por
 * empresa durante la petición.
 */
class Preferences
{
    /** @var array<int, array<string, mixed>> */
    private array $cache = [];

    public function __construct(private readonly CompanyContext $context) {}

    public function boolean(string $key, ?int $companyId = null): bool
    {
        return (bool) $this->get($key, $companyId);
    }

    public function integer(string $key, ?int $companyId = null): int
    {
        $value = $this->get($key, $companyId);

        return is_numeric($value) ? (int) $value : 0;
    }

    /** Decimal o texto como string. */
    public function string(string $key, ?int $companyId = null): string
    {
        $value = $this->get($key, $companyId);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return list<string>
     */
    public function list(string $key, ?int $companyId = null): array
    {
        $value = $this->get($key, $companyId);

        return is_array($value) ? array_values(array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $value)) : [];
    }

    /**
     * Código interno con prefijo y relleno configurables (V-000123).
     */
    public function code(string $prefixKey, int $number, ?int $companyId = null): string
    {
        return $this->string($prefixKey, $companyId)
            .str_pad((string) $number, max(1, $this->integer('number_padding', $companyId)), '0', STR_PAD_LEFT);
    }

    public function get(string $key, ?int $companyId = null): mixed
    {
        $all = $this->all($companyId);

        if (! array_key_exists($key, $all)) {
            throw new InvalidArgumentException("Preferencia desconocida: {$key}");
        }

        return $all[$key];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(?int $companyId = null): array
    {
        $companyId ??= $this->context->companyOrFail()->id;

        return $this->cache[$companyId] ??= $this->load($companyId);
    }

    /**
     * Valida y guarda. Acepta un subconjunto de claves.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(Company $company, User $user, array $input): void
    {
        $definitions = PreferenceCatalog::definitions();
        $input = array_intersect_key($input, $definitions);

        foreach ($input as $key => $value) {
            if ($definitions[$key]['type'] === 'string' && is_scalar($value)) {
                $text = trim((string) $value);
                $input[$key] = ($definitions[$key]['uppercase'] ?? false) ? mb_strtoupper($text) : $text;
            }
        }
        $current = $this->all($company->id);
        $merged = array_merge($current, $input);

        $validator = Validator::make($merged, $this->rules(), [], $this->attributes());
        $validator->after(function (ValidatorInstance $v) use ($merged): void {
            $enabled = is_array($merged['sales_enabled_document_kinds'] ?? null) ? $merged['sales_enabled_document_kinds'] : [];

            if (! in_array($merged['sales_default_document_kind'] ?? null, $enabled, true)) {
                $v->errors()->add('sales_default_document_kind', 'El comprobante predeterminado debe estar entre los disponibles.');
            }
        });
        $validator->validate();

        $normalized = [];
        foreach ($definitions as $key => $definition) {
            $normalized[$key] = $this->normalize($definition, $merged[$key]);
        }

        $settings = $company->settingsOrDefault();
        $json = [];
        $changed = [];

        foreach ($definitions as $key => $definition) {
            if ($normalized[$key] !== $current[$key]) {
                $changed[$key] = ['antes' => $current[$key], 'despues' => $normalized[$key]];
            }

            if ($definition['column'] ?? false) {
                $settings->setAttribute($key, $normalized[$key]);
            } elseif ($normalized[$key] !== $definition['default']) {
                $json[$key] = $normalized[$key];
            }
        }

        $settings->setAttribute('preferences', $json === [] ? null : $json);
        $settings->save();
        unset($this->cache[$company->id]);

        if ($changed !== []) {
            activity('configuracion')->performedOn($company)->causedBy($user)->event('updated')
                ->withProperties(['preferencias' => $changed])
                ->log('Preferencias de operación actualizadas');
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (PreferenceCatalog::definitions() as $key => $d) {
            $bounds = array_values(array_filter([
                isset($d['min']) ? 'min:'.$d['min'] : null,
                isset($d['max']) ? 'max:'.$d['max'] : null,
            ]));

            switch ($d['type']) {
                case 'boolean':
                    $rules[$key] = ['required', 'boolean'];
                    break;
                case 'integer':
                    $rules[$key] = ['required', 'integer', ...$bounds];
                    break;
                case 'decimal':
                    $rules[$key] = ['required', 'numeric', 'decimal:0,2', ...$bounds];
                    break;
                case 'string':
                    $rules[$key] = ['nullable', 'string', 'max:50', ...(isset($d['pattern']) ? ['regex:'.$d['pattern']] : [])];
                    break;
                case 'select':
                    $rules[$key] = ['required', Rule::in(array_map('strval', array_keys($d['options'] ?? [])))];
                    break;
                case 'multiselect':
                    $rules[$key] = ['required', 'array', 'min:1'];
                    $rules[$key.'.*'] = ['distinct', Rule::in(array_map('strval', array_keys($d['options'] ?? [])))];
                    break;
                case 'decimal_list':
                    $rules[$key] = ['required', 'array', 'min:1', 'max:30'];
                    $rules[$key.'.*'] = ['numeric', 'gt:0', 'max:99999999', 'decimal:0,2'];
                    break;
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        $attributes = [];

        foreach (PreferenceCatalog::definitions() as $key => $d) {
            $attributes[$key] = mb_strtolower($d['label']);
            $attributes[$key.'.*'] = mb_strtolower($d['label']);
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $companyId): array
    {
        $settings = CompanySetting::withoutGlobalScope('company')->where('company_id', $companyId)->first();
        $stored = $settings->preferences ?? [];
        $values = [];

        foreach (PreferenceCatalog::definitions() as $key => $definition) {
            $raw = ($definition['column'] ?? false)
                ? ($settings?->getAttribute($key) ?? $definition['default'])
                : ($stored[$key] ?? $definition['default']);

            try {
                $values[$key] = $this->normalize($definition, $raw);
            } catch (\Throwable) {
                $values[$key] = $definition['default'];
            }
        }

        return $values;
    }

    /**
     * @param  array{type: string, default: mixed, uppercase?: bool}  $definition
     */
    private function normalize(array $definition, mixed $value): mixed
    {
        return match ($definition['type']) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer' => is_numeric($value) ? (int) $value : $definition['default'],
            'decimal' => (string) BigDecimal::of(is_scalar($value) ? (string) $value : '0')->toScale(2, RoundingMode::HalfUp),
            'string' => is_scalar($value)
                ? (($definition['uppercase'] ?? false) ? mb_strtoupper(trim((string) $value)) : trim((string) $value))
                : '',
            'select' => is_scalar($value) ? (string) $value : $definition['default'],
            'multiselect' => is_array($value) ? array_values(array_unique(array_map('strval', array_filter($value, 'is_scalar')))) : $definition['default'],
            'decimal_list' => $this->decimalList($value),
            default => throw ValidationException::withMessages(['preferences' => 'Tipo de preferencia no soportado.']),
        };
    }

    /**
     * Lista de decimales sin repetidos, en el orden indicado.
     *
     * @return list<string>
     */
    private function decimalList(mixed $value): array
    {
        $items = is_array($value) ? $value : [];
        $decimals = [];

        foreach ($items as $item) {
            if (is_scalar($item) && is_numeric($item)) {
                $decimals[] = (string) BigDecimal::of((string) $item)->toScale(2, RoundingMode::HalfUp);
            }
        }

        return array_values(array_unique($decimals));
    }
}
