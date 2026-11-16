<?php

namespace App\Domain\Reports\Support;

use Carbon\CarbonImmutable;

/**
 * Filtros ya validados de un reporte. Se guardan tal cual en la exportación
 * para que la cola genere exactamente lo que el usuario vio.
 */
final readonly class ReportParameters
{
    /**
     * @param  array<string, string>  $values
     */
    public function __construct(
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?int $establishmentId,
        public array $values = [],
    ) {}

    public function value(string $key): ?string
    {
        $value = $this->values[$key] ?? null;

        return $value === null || $value === '' ? null : $value;
    }

    public function flag(string $key): bool
    {
        return ($this->values[$key] ?? '') === '1';
    }

    public function start(): CarbonImmutable
    {
        return ($this->from ?? CarbonImmutable::today()->startOfMonth())->startOfDay();
    }

    public function end(): CarbonImmutable
    {
        return ($this->to ?? CarbonImmutable::today())->endOfDay();
    }

    /**
     * @return array{desde: string|null, hasta: string|null, sucursal: int|null, valores: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'desde' => $this->from?->toDateString(),
            'hasta' => $this->to?->toDateString(),
            'sucursal' => $this->establishmentId,
            'valores' => $this->values,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $values = is_array($data['valores'] ?? null) ? $data['valores'] : [];

        return new self(
            is_string($data['desde'] ?? null) ? CarbonImmutable::parse($data['desde']) : null,
            is_string($data['hasta'] ?? null) ? CarbonImmutable::parse($data['hasta']) : null,
            is_numeric($data['sucursal'] ?? null) ? (int) $data['sucursal'] : null,
            array_map(fn ($v) => is_scalar($v) ? (string) $v : '', array_filter($values, 'is_string', ARRAY_FILTER_USE_KEY)),
        );
    }
}
