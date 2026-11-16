<?php

namespace App\Domain\Sales\Support;

/**
 * Resultado del cálculo de una línea. Importes como string decimal.
 */
final readonly class CalculatedLine
{
    public function __construct(
        public string $quantity,
        public string $unitPrice,
        public string $unitValue,
        public string $gross,
        public string $discount,
        public string $base,
        public string $igv,
        public string $icbper,
        public string $total,
    ) {}
}
