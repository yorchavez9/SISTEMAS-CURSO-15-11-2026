<?php

namespace App\Domain\Inventory\Enums;

/**
 * Tipos de movimiento del kardex. Los de venta se usan desde la Fase 7.
 */
enum MovementType: string
{
    case InitialStock = 'inventario_inicial';
    case Entry = 'entrada';
    case Exit = 'salida';
    case CountGain = 'conteo_sobrante';
    case CountLoss = 'conteo_faltante';
    case TransferOut = 'transferencia_salida';
    case TransferIn = 'transferencia_entrada';
    case TransferReturn = 'transferencia_retorno';
    case Sale = 'venta';
    case SaleReturn = 'devolucion_venta';

    public function label(): string
    {
        return match ($this) {
            self::InitialStock => 'Inventario inicial',
            self::Entry => 'Entrada',
            self::Exit => 'Salida',
            self::CountGain => 'Conteo (sobrante)',
            self::CountLoss => 'Conteo (faltante)',
            self::TransferOut => 'Transferencia enviada',
            self::TransferIn => 'Transferencia recibida',
            self::TransferReturn => 'Transferencia anulada (retorno)',
            self::Sale => 'Venta',
            self::SaleReturn => 'Devolución de venta',
        };
    }

    public function isIncoming(): bool
    {
        return in_array($this, [self::InitialStock, self::Entry, self::CountGain, self::TransferIn, self::TransferReturn, self::SaleReturn], true);
    }
}
