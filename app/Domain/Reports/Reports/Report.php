<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Reports\Support\ReportParameters;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Reporte local (MySQL). Declara sus filtros y columnas para que la pantalla,
 * la vista previa y las exportaciones se construyan solas; `rows()` produce
 * las filas de una en una (streaming) para no cargar todo en memoria.
 *
 * @phpstan-type Filter array{key: string, label: string, type: 'date_range'|'establishment'|'select'|'text'|'checkbox', options?: array<string, string>}
 * @phpstan-type Column array{key: string, label: string, type: 'text'|'money'|'number'|'date'|'datetime'|'percent', total?: bool}
 */
abstract class Report
{
    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /** Grupo en el índice de reportes. */
    abstract public function group(): string;

    public function permission(): string
    {
        return 'reports.view';
    }

    /**
     * @return list<Filter>
     */
    public function filters(): array
    {
        return [self::dateRange(), self::establishment()];
    }

    /**
     * @return list<Column>
     */
    abstract public function columns(ReportParameters $parameters): array;

    /**
     * @return iterable<array<string, string|int|float|null>>
     */
    abstract public function rows(ReportParameters $parameters): iterable;

    public function usesDates(): bool
    {
        return in_array('date_range', array_column($this->filters(), 'type'), true);
    }

    /**
     * @return Filter
     */
    protected static function dateRange(): array
    {
        return ['key' => 'rango', 'label' => 'Fechas', 'type' => 'date_range'];
    }

    /**
     * @return Filter
     */
    protected static function establishment(): array
    {
        return ['key' => 'sucursal', 'label' => 'Sucursal', 'type' => 'establishment'];
    }

    /**
     * @param  array<string, string>  $options
     * @return Filter
     */
    protected static function select(string $key, string $label, array $options): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'select', 'options' => $options];
    }

    /**
     * @return Filter
     */
    protected static function text(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'text'];
    }

    /**
     * @return Filter
     */
    protected static function checkbox(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'checkbox'];
    }

    protected static function money(mixed $value): string
    {
        return (string) BigDecimal::of(is_numeric($value) ? (string) $value : '0')->toScale(2, RoundingMode::HalfUp);
    }

    protected static function number(mixed $value): string
    {
        return (string) BigDecimal::of(is_numeric($value) ? (string) $value : '0')->toScale(4, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }
}
