<?php

namespace App\Domain\Sales\Support;

use App\Domain\Catalog\Enums\IgvAffectation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Cálculo tributario de una venta (docs/analisis/04 §5.4). Puro: no toca
 * la base de datos. Precios con IGV incluido, como `precio_unitario` de la API.
 *
 * Por línea (tasa t; IVAP con su propia tasa, configurable):
 * - importe = round(precio × cantidad − descuento, 2)   (lo que paga el cliente)
 * - base    = round(importe / (1 + t), 2) si es gravada; importe si no lo es
 * - igv     = importe − base (0 si no es gravada)
 * - icbper  = round(cantidad × monto ICBPER, 2) si aplica
 * - total   = base + igv + icbper
 *
 * Decisión (Fase 7): el IGV se obtiene por diferencia para que el total sea
 * exactamente el precio mostrado (con round(base × t) un producto de S/ 10
 * daría S/ 9.99). Difiere de round(base × t) en 0.01 como máximo, dentro de
 * la tolerancia de SUNAT. A confirmar contra la API en la Fase 1.
 *
 * Los descuentos se expresan con IGV (lo que ve el cliente). El descuento
 * global se prorratea entre las líneas según su importe neto; la última
 * línea con importe recibe el residuo del redondeo.
 *
 * Es la referencia: el frontend replica este cálculo solo para mostrar.
 */
final class SaleCalculator
{
    /**
     * @param  string  $igvRatePercent  p. ej. "18" o "18.0000"
     * @param  string  $ivapRatePercent  tasa del IVAP (afectación 17), p. ej. "4"
     * @param  list<array{quantity: string, unit_price: string, discount?: string|null, affectation: IgvAffectation, icbper?: bool}>  $lines
     */
    public function calculate(string $igvRatePercent, string $icbperAmount, array $lines, string $globalDiscount = '0', string $ivapRatePercent = '4'): CalculatedSale
    {
        if ($lines === []) {
            throw new InvalidArgumentException('La venta no tiene ítems.');
        }

        $rate = BigDecimal::of($igvRatePercent)->dividedBy(100, 6, RoundingMode::HalfUp);
        $ivapRate = BigDecimal::of($ivapRatePercent)->dividedBy(100, 6, RoundingMode::HalfUp);
        $global = $this->money($globalDiscount);

        if ($global->isNegative()) {
            throw new InvalidArgumentException('El descuento global no puede ser negativo.');
        }

        // 1) Bruto y neto de cada línea antes del descuento global.
        $prepared = [];
        $sumNet = BigDecimal::zero();

        foreach ($lines as $index => $line) {
            $quantity = BigDecimal::of($line['quantity']);
            $price = BigDecimal::of($line['unit_price']);
            $discount = $this->money($line['discount'] ?? '0');

            if ($quantity->isLessThanOrEqualTo(0)) {
                throw new InvalidArgumentException('La cantidad de la línea '.($index + 1).' debe ser mayor que cero.');
            }

            if ($price->isNegative() || $discount->isNegative()) {
                throw new InvalidArgumentException('Precio y descuento de la línea '.($index + 1).' no pueden ser negativos.');
            }

            $gross = $this->money($quantity->multipliedBy($price));

            if ($discount->isGreaterThan($gross)) {
                throw new InvalidArgumentException('El descuento de la línea '.($index + 1).' supera su importe.');
            }

            $net = $gross->minus($discount);
            $sumNet = $sumNet->plus($net);
            $prepared[] = compact('quantity', 'price', 'discount', 'gross', 'net') + ['line' => $line];
        }

        if ($global->isGreaterThan($sumNet)) {
            throw new InvalidArgumentException('El descuento global supera el importe de la venta.');
        }

        // 2) Prorrateo del descuento global.
        $shares = $this->allocate($global, array_map(fn (array $p) => $p['net'], $prepared), $sumNet);

        // 3) Base, IGV, ICBPER y total por línea.
        $calculated = [];
        $totals = [
            'op_gravadas' => BigDecimal::zero(),
            'op_exoneradas' => BigDecimal::zero(),
            'op_inafectas' => BigDecimal::zero(),
            'op_exportacion' => BigDecimal::zero(),
            'igv' => BigDecimal::zero(),
            'icbper' => BigDecimal::zero(),
            'total' => BigDecimal::zero(),
            'discount' => BigDecimal::zero(),
        ];

        foreach ($prepared as $i => $p) {
            /** @var IgvAffectation $affectation */
            $affectation = $p['line']['affectation'];
            $discount = $p['discount']->plus($shares[$i]);
            $amount = $p['quantity']->multipliedBy($p['price'])->minus($discount);
            $lineRate = match ($affectation) {
                IgvAffectation::Taxed => $rate,
                IgvAffectation::Ivap => $ivapRate,
                default => BigDecimal::zero(),
            };

            if ($affectation->isTaxed()) {
                $divisor = BigDecimal::one()->plus($lineRate);
                $unitValue = $p['price']->dividedBy($divisor, 6, RoundingMode::HalfUp);
                $charged = $this->money($amount);
                $base = $charged->dividedBy($divisor, 2, RoundingMode::HalfUp);
                $igv = $charged->minus($base);
            } else {
                $unitValue = $p['price']->toScale(6, RoundingMode::HalfUp);
                $base = $this->money($amount);
                $igv = BigDecimal::zero()->toScale(2);
            }

            $icbper = ($p['line']['icbper'] ?? false)
                ? $this->money($p['quantity']->multipliedBy($icbperAmount))
                : BigDecimal::zero()->toScale(2);
            $total = $base->plus($igv)->plus($icbper);

            $calculated[] = new CalculatedLine(
                quantity: (string) $p['quantity']->toScale(4, RoundingMode::HalfUp),
                unitPrice: (string) $p['price']->toScale(6, RoundingMode::HalfUp),
                unitValue: (string) $unitValue,
                gross: (string) $p['gross'],
                discount: (string) $discount,
                base: (string) $base,
                igv: (string) $igv,
                icbper: (string) $icbper,
                total: (string) $total,
            );

            $bucket = match ($affectation) {
                IgvAffectation::Taxed, IgvAffectation::Ivap => 'op_gravadas',
                IgvAffectation::Exempt => 'op_exoneradas',
                IgvAffectation::Unaffected => 'op_inafectas',
                IgvAffectation::Export => 'op_exportacion',
            };

            $totals[$bucket] = $totals[$bucket]->plus($base);
            $totals['igv'] = $totals['igv']->plus($igv);
            $totals['icbper'] = $totals['icbper']->plus($icbper);
            $totals['total'] = $totals['total']->plus($total);
            $totals['discount'] = $totals['discount']->plus($discount);
        }

        return new CalculatedSale(
            lines: $calculated,
            opGravadas: (string) $totals['op_gravadas']->toScale(2),
            opExoneradas: (string) $totals['op_exoneradas']->toScale(2),
            opInafectas: (string) $totals['op_inafectas']->toScale(2),
            opExportacion: (string) $totals['op_exportacion']->toScale(2),
            globalDiscount: (string) $global,
            totalDiscount: (string) $totals['discount']->toScale(2),
            igv: (string) $totals['igv']->toScale(2),
            icbper: (string) $totals['icbper']->toScale(2),
            total: (string) $totals['total']->toScale(2),
        );
    }

    /**
     * Reparte $amount en proporción a $weights (2 decimales); el residuo va a
     * la última línea con peso.
     *
     * @param  list<BigDecimal>  $weights
     * @return list<BigDecimal>
     */
    private function allocate(BigDecimal $amount, array $weights, BigDecimal $sum): array
    {
        $shares = array_fill(0, count($weights), BigDecimal::zero()->toScale(2));

        if ($amount->isZero() || $sum->isZero()) {
            return $shares;
        }

        $last = null;
        foreach ($weights as $i => $weight) {
            if ($weight->isPositive()) {
                $last = $i;
            }
        }

        $assigned = BigDecimal::zero();
        foreach ($weights as $i => $weight) {
            if ($i === $last) {
                $shares[$i] = $amount->minus($assigned)->toScale(2);
                break;
            }

            $share = $amount->multipliedBy($weight)->dividedBy($sum, 2, RoundingMode::HalfUp);
            $shares[$i] = $share;
            $assigned = $assigned->plus($share);
        }

        return array_values($shares);
    }

    private function money(BigDecimal|string $value): BigDecimal
    {
        return BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
    }
}
