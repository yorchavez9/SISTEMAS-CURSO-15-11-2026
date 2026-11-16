<?php

namespace App\Domain\Cash\Enums;

enum CashMovementType: string
{
    case SaleIncome = 'ingreso_venta';
    case CollectionIncome = 'ingreso_cobro';
    case SaleRefund = 'egreso_devolucion';
    case ManualIncome = 'ingreso_manual';
    case ManualExpense = 'egreso_manual';
    case Withdrawal = 'retiro';

    public function label(): string
    {
        return match ($this) {
            self::SaleIncome => 'Venta',
            self::CollectionIncome => 'Cobro de crédito',
            self::SaleRefund => 'Devolución / anulación',
            self::ManualIncome => 'Ingreso manual',
            self::ManualExpense => 'Egreso manual',
            self::Withdrawal => 'Retiro',
        };
    }

    public function isManual(): bool
    {
        return in_array($this, [self::ManualIncome, self::ManualExpense, self::Withdrawal], true);
    }

    public function isOutgoing(): bool
    {
        return in_array($this, [self::SaleRefund, self::ManualExpense, self::Withdrawal], true);
    }
}
