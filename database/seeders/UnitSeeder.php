<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * Unidades de medida de uso común del catálogo 03 SUNAT (UN/ECE Rec. 20).
 * Idempotente. NIU y ZZ son las de los ejemplos de la colección.
 */
class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['NIU', 'Unidad (bienes)', 'und', false],
            ['ZZ', 'Unidad (servicios)', 'serv', true],
            ['KGM', 'Kilogramo', 'kg', false],
            ['GRM', 'Gramo', 'g', false],
            ['TNE', 'Tonelada', 't', false],
            ['LTR', 'Litro', 'l', false],
            ['MLT', 'Mililitro', 'ml', false],
            ['GLL', 'Galón', 'gal', false],
            ['MTR', 'Metro', 'm', false],
            ['CMT', 'Centímetro', 'cm', false],
            ['MTK', 'Metro cuadrado', 'm²', false],
            ['MTQ', 'Metro cúbico', 'm³', false],
            ['BX', 'Caja', 'caja', false],
            ['PK', 'Paquete', 'paq', false],
            ['DZN', 'Docena', 'doc', false],
            ['SA', 'Saco', 'saco', false],
            ['BG', 'Bolsa', 'bolsa', false],
            ['BO', 'Botella', 'bot', false],
            ['CA', 'Lata', 'lata', false],
            ['SET', 'Juego', 'jgo', false],
            ['PR', 'Par', 'par', false],
            ['KT', 'Kit', 'kit', false],
            ['RO', 'Rollo', 'rollo', false],
            ['HUR', 'Hora', 'h', true],
            ['DAY', 'Día', 'día', true],
            ['MON', 'Mes', 'mes', true],
        ];

        foreach ($units as [$code, $name, $symbol, $service]) {
            Unit::query()->updateOrCreate(
                ['sunat_code' => $code],
                ['name' => $name, 'symbol' => $symbol, 'is_service' => $service, 'is_active' => true],
            );
        }
    }
}
