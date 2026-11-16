<?php

namespace App\Domain\Inventory\Enums;

/**
 * Movimientos manuales de inventario y sus motivos.
 */
enum AdjustmentKind: string
{
    case Entry = 'entrada';
    case Exit = 'salida';
    case Count = 'conteo';

    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Entrada',
            self::Exit => 'Salida',
            self::Count => 'Conteo físico',
        };
    }

    /**
     * @return array<string, string>
     */
    public function reasons(): array
    {
        return match ($this) {
            self::Entry => [
                'inventario_inicial' => 'Inventario inicial',
                'compra' => 'Compra a proveedor',
                'produccion' => 'Producción propia',
                'otro' => 'Otro',
            ],
            self::Exit => [
                'merma' => 'Merma',
                'danio' => 'Producto dañado',
                'vencimiento' => 'Producto vencido',
                'consumo_interno' => 'Consumo interno',
                'otro' => 'Otro',
            ],
            self::Count => [
                'conteo' => 'Conteo físico',
            ],
        };
    }

    /**
     * @return list<array{value: string, label: string, reasons: list<array{value: string, label: string}>}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => [
            'value' => $kind->value,
            'label' => $kind->label(),
            'reasons' => array_map(
                fn (string $value, string $label) => ['value' => $value, 'label' => $label],
                array_keys($kind->reasons()),
                array_values($kind->reasons()),
            ),
        ], self::cases());
    }
}
