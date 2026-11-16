<?php

namespace Tests\Unit;

use App\Rules\Ruc;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RucTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function rucs(): array
    {
        return [
            'SUNAT' => ['20131312955', true],
            'dígito verificador incorrecto' => ['20131312954', false],
            // 1·5+0·4+4·3+6·2+0·7+2·6+7·5+8·4+9·3+7·2 = 149; 149 mod 11 = 6; 11-6 = 5
            'persona natural con negocio' => ['10460278975', true],
            'prefijo inválido' => ['30131312955', false],
            'longitud incorrecta' => ['2013131295', false],
            'con letras' => ['2013131295A', false],
        ];
    }

    #[DataProvider('rucs')]
    public function test_validates_ruc(string $ruc, bool $expected): void
    {
        $this->assertSame($expected, Ruc::isValid($ruc));
    }

    public function test_generated_rucs_are_valid(): void
    {
        foreach (['10', '20'] as $prefix) {
            for ($i = 0; $i < 50; $i++) {
                $this->assertTrue(Ruc::isValid(Ruc::generate($prefix)));
            }
        }
    }

    public function test_check_digit_follows_the_modulo_11_rule(): void
    {
        // 2·5+0·4+1·3+3·2+1·7+3·6+1·5+2·4+9·3+5·2 = 94; 94 mod 11 = 6; 11-6 = 5
        $this->assertSame(5, Ruc::checkDigit('2013131295'));
    }
}
