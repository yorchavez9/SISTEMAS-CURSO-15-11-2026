<?php

namespace App\Domain\Sales\Support;

/**
 * Totales de la venta calculados por SaleCalculator.
 */
final readonly class CalculatedSale
{
    /**
     * @param  list<CalculatedLine>  $lines
     */
    public function __construct(
        public array $lines,
        public string $opGravadas,
        public string $opExoneradas,
        public string $opInafectas,
        public string $opExportacion,
        public string $globalDiscount,
        public string $totalDiscount,
        public string $igv,
        public string $icbper,
        public string $total,
    ) {}
}
