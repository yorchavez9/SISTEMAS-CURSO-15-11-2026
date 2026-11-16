<?php

namespace App\Http\Requests\Configuration;

use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.company.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (is_array($items)) {
            $this->merge(['items' => array_map(fn ($item) => is_array($item)
                ? ['series' => strtoupper(trim((string) ($item['series'] ?? '')))] + $item
                : $item, $items)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'establishment_id' => ['required', 'integer', Rule::exists('establishments', 'id')->where('company_id', $companyId)],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.document_type' => ['required', Rule::enum(SeriesType::class)],
            'items.*.series' => ['required', 'string', 'size:4', 'distinct'],
            'items.*.initial_number' => ['nullable', 'integer', 'min:0', 'max:99999999'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $items = $this->input('items');

            if (! is_array($items)) {
                return;
            }

            foreach ($items as $index => $item) {
                $type = SeriesType::tryFrom((string) ($item['document_type'] ?? ''));
                $series = (string) ($item['series'] ?? '');

                if ($type !== null && preg_match($type->pattern(), $series) !== 1) {
                    $validator->errors()->add("items.{$index}.series", "La serie {$series} no corresponde a {$type->label()} (ejemplo: {$type->example()}).");
                }
            }
        }];
    }

    public function establishmentId(): int
    {
        return $this->integer('establishment_id');
    }

    /**
     * @return list<array{document_type: SeriesType, series: string, initial_number: int}>
     */
    public function items(): array
    {
        $items = $this->validated('items', []);

        return array_values(array_map(fn (array $item) => [
            'document_type' => SeriesType::from((string) $item['document_type']),
            'series' => (string) $item['series'],
            'initial_number' => (int) ($item['initial_number'] ?? 0),
        ], is_array($items) ? array_filter($items, 'is_array') : []));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'establishment_id' => 'sucursal',
            'items.*.document_type' => 'tipo de comprobante',
            'items.*.series' => 'serie',
            'items.*.initial_number' => 'correlativo inicial',
        ];
    }
}
