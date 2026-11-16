<?php

namespace Tests\Unit;

use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Sales\Support\SaleCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Casos dorados tomados de los ejemplos de la colección Postman
 * (carpeta «04. Facturas»), calculados a mano con IGV 18 %.
 */
class SaleCalculatorTest extends TestCase
{
    /**
     * @return array<string, array{0: list<array<string, mixed>>, 1: string, 2: array<string, string>}>
     */
    public static function goldenCases(): array
    {
        $taxed = IgvAffectation::Taxed;

        return [
            'factura básica (2360 → 2000 + 360)' => [
                [['quantity' => '1', 'unit_price' => '2360', 'affectation' => $taxed]],
                '0',
                ['op_gravadas' => '2000.00', 'igv' => '360.00', 'total' => '2360.00'],
            ],
            'factura con código de producto (354 + 118)' => [
                [
                    ['quantity' => '1', 'unit_price' => '354', 'affectation' => $taxed],
                    ['quantity' => '1', 'unit_price' => '118', 'affectation' => $taxed],
                ],
                '0',
                ['op_gravadas' => '400.00', 'igv' => '72.00', 'total' => '472.00'],
            ],
            'factura crédito (10 × 118)' => [
                [['quantity' => '10', 'unit_price' => '118', 'affectation' => $taxed]],
                '0',
                ['op_gravadas' => '1000.00', 'igv' => '180.00', 'total' => '1180.00'],
            ],
            'exonerada (servicios médicos)' => [
                [['quantity' => '1', 'unit_price' => '200', 'affectation' => IgvAffectation::Exempt]],
                '0',
                ['op_gravadas' => '0.00', 'op_exoneradas' => '200.00', 'igv' => '0.00', 'total' => '200.00'],
            ],
            'exportación (12 × 50)' => [
                [['quantity' => '12', 'unit_price' => '50', 'affectation' => IgvAffectation::Export]],
                '0',
                ['op_exportacion' => '600.00', 'igv' => '0.00', 'total' => '600.00'],
            ],
            'inafecta (2 × 50)' => [
                [['quantity' => '2', 'unit_price' => '50', 'affectation' => IgvAffectation::Unaffected]],
                '0',
                ['op_inafectas' => '100.00', 'igv' => '0.00', 'total' => '100.00'],
            ],
            'con detracción (1000 → 847.46 + 152.54)' => [
                [['quantity' => '1', 'unit_price' => '1000', 'affectation' => $taxed]],
                '0',
                ['op_gravadas' => '847.46', 'igv' => '152.54', 'total' => '1000.00'],
            ],
            'anticipo (2 × 118)' => [
                [['quantity' => '2', 'unit_price' => '118', 'affectation' => $taxed]],
                '0',
                ['op_gravadas' => '200.00', 'igv' => '36.00', 'total' => '236.00'],
            ],
            'descuento por línea (4 con IGV en cuadernos)' => [
                [
                    ['quantity' => '10', 'unit_price' => '2.36', 'discount' => '4', 'affectation' => $taxed],
                    ['quantity' => '1', 'unit_price' => '59', 'affectation' => $taxed],
                ],
                '0',
                ['op_gravadas' => '66.61', 'igv' => '11.99', 'total' => '78.60', 'total_discount' => '4.00'],
            ],
            'ICBPER (2 × 118 + 4 bolsas a 0.059, factor 0.20)' => [
                [
                    ['quantity' => '2', 'unit_price' => '118', 'affectation' => $taxed],
                    ['quantity' => '4', 'unit_price' => '0.059', 'affectation' => $taxed, 'icbper' => true],
                ],
                '0',
                ['op_gravadas' => '200.20', 'igv' => '36.04', 'icbper' => '0.80', 'total' => '237.04'],
            ],
        ];
    }

    /**
     * @param  list<array{quantity: string, unit_price: string, discount?: string|null, affectation: IgvAffectation, icbper?: bool}>  $lines
     * @param  array<string, string>  $expected
     */
    #[DataProvider('goldenCases')]
    public function test_golden_cases_from_postman_collection(array $lines, string $global, array $expected): void
    {
        $result = (new SaleCalculator)->calculate('18.0000', '0.20', $lines, $global);

        $actual = [
            'op_gravadas' => $result->opGravadas,
            'op_exoneradas' => $result->opExoneradas,
            'op_inafectas' => $result->opInafectas,
            'op_exportacion' => $result->opExportacion,
            'igv' => $result->igv,
            'icbper' => $result->icbper,
            'total' => $result->total,
            'total_discount' => $result->totalDiscount,
        ];

        foreach ($expected as $key => $value) {
            $this->assertSame($value, $actual[$key], $key);
        }
    }

    public function test_line_values(): void
    {
        $result = (new SaleCalculator)->calculate('18', '0.50', [
            ['quantity' => '1', 'unit_price' => '2360', 'affectation' => IgvAffectation::Taxed],
        ]);

        $line = $result->lines[0];
        $this->assertSame('2000.000000', $line->unitValue);
        $this->assertSame('2360.000000', $line->unitPrice);
        $this->assertSame('2000.00', $line->base);
        $this->assertSame('360.00', $line->igv);
        $this->assertSame('2360.00', $line->total);
    }

    public function test_global_discount_is_prorated_and_sums_exactly(): void
    {
        // Ejemplo «Factura descuento global»: 10 × 2.36 + 59 = 82.60, descuento 3.00.
        $result = (new SaleCalculator)->calculate('18', '0.50', [
            ['quantity' => '10', 'unit_price' => '2.36', 'affectation' => IgvAffectation::Taxed],
            ['quantity' => '1', 'unit_price' => '59', 'affectation' => IgvAffectation::Taxed],
        ], '3');

        $this->assertSame('0.86', $result->lines[0]->discount); // 3 × 23.60 / 82.60 = 0.857
        $this->assertSame('2.14', $result->lines[1]->discount); // residuo
        $this->assertSame('3.00', $result->globalDiscount);
        $this->assertSame('3.00', $result->totalDiscount);
        $this->assertSame('79.60', $result->total);
        $this->assertSame('67.46', $result->opGravadas); // 19.27 + 48.19
    }

    public function test_ivap_uses_four_percent(): void
    {
        $result = (new SaleCalculator)->calculate('18', '0.50', [
            ['quantity' => '1', 'unit_price' => '104', 'affectation' => IgvAffectation::Ivap],
        ]);

        $this->assertSame('100.00', $result->opGravadas);
        $this->assertSame('4.00', $result->igv);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function chargedAmounts(): array
    {
        return [
            '1 × 10.00' => ['1', '10'],
            '10 × 10.00' => ['10', '10'],
            '3 × 0.99' => ['3', '0.99'],
            '7 × 13.33' => ['7', '13.33'],
            '2.5 kg × 4.39' => ['2.5', '4.39'],
        ];
    }

    #[DataProvider('chargedAmounts')]
    public function test_total_is_exactly_the_displayed_price(string $quantity, string $price): void
    {
        $result = (new SaleCalculator)->calculate('18', '0.50', [
            ['quantity' => $quantity, 'unit_price' => $price, 'affectation' => IgvAffectation::Taxed],
        ]);

        $expected = BigDecimal::of($quantity)->multipliedBy($price)->toScale(2, RoundingMode::HalfUp);
        $this->assertSame((string) $expected, $result->total);

        // El IGV no se aleja más de 0.01 de round(base × t).
        $strict = BigDecimal::of($result->opGravadas)->multipliedBy('0.18')->toScale(2, RoundingMode::HalfUp);
        $this->assertTrue(BigDecimal::of($result->igv)->minus($strict)->abs()->isLessThanOrEqualTo('0.01'));
    }

    public function test_rejects_discount_greater_than_line(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SaleCalculator)->calculate('18', '0.50', [
            ['quantity' => '1', 'unit_price' => '10', 'discount' => '10.01', 'affectation' => IgvAffectation::Taxed],
        ]);
    }

    public function test_rejects_global_discount_greater_than_sale(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SaleCalculator)->calculate('18', '0.50', [
            ['quantity' => '1', 'unit_price' => '10', 'affectation' => IgvAffectation::Taxed],
        ], '10.01');
    }
}
