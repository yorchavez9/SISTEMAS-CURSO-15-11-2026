<?php

namespace App\Domain\Security;

/**
 * Roles predefinidos. Son globales (company_id = null en la tabla roles):
 * existen una sola vez y se asignan por empresa. Las empresas pueden crear
 * además roles propios.
 */
enum SystemRole: string
{
    case Administrator = 'Administrador';
    case Supervisor = 'Supervisor';
    case Seller = 'Vendedor';
    case Cashier = 'Cajero';

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Administrator => PermissionCatalog::all(),
            self::Supervisor => [
                'dashboard.view', 'reports.view.all_branches',
                'sales.view', 'sales.view.all', 'sales.create', 'sales.discount.override', 'sales.void', 'sales.collect',
                'billing.view', 'billing.issue', 'billing.retry', 'billing.correct', 'billing.credit_note',
                'billing.debit_note', 'billing.void', 'billing.guides', 'billing.series.choose',
                'products.view', 'products.manage', 'products.prices',
                'customers.view', 'customers.manage',
                'inventory.view', 'inventory.adjust', 'inventory.approve', 'inventory.transfer',
                'cash.open', 'cash.movements', 'cash.close.any', 'cash.view.all',
                'reports.view', 'reports.export',
                'activity.view',
                'settings.view',
            ],
            self::Seller => [
                'dashboard.view',
                'sales.view', 'sales.create',
                'billing.view', 'billing.issue',
                'products.view',
                'customers.view', 'customers.manage',
                'inventory.view',
                'cash.open',
            ],
            self::Cashier => [
                'dashboard.view',
                'sales.view', 'sales.create', 'sales.collect',
                'billing.view', 'billing.issue',
                'products.view',
                'customers.view', 'customers.manage',
                'cash.open', 'cash.movements',
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
