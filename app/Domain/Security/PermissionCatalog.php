<?php

namespace App\Domain\Security;

/**
 * Catálogo único de permisos (docs/analisis/04 §5.9). Formato `modulo.accion`.
 * Agregar aquí los permisos de cada módulo nuevo y volver a ejecutar
 * `php artisan db:seed --class=PermissionSeeder` (es idempotente).
 */
final class PermissionCatalog
{
    /**
     * @return array<string, array{label: string, permissions: array<string, string>}>
     */
    public static function groups(): array
    {
        return [
            'dashboard' => [
                'label' => 'Panel',
                'permissions' => [
                    'dashboard.view' => 'Ver el panel',
                    'reports.view.all_branches' => 'Ver datos de todas las sucursales',
                ],
            ],
            'sales' => [
                'label' => 'Ventas',
                'permissions' => [
                    'sales.view' => 'Ver ventas',
                    'sales.view.all' => 'Ver ventas de otros vendedores',
                    'sales.create' => 'Registrar ventas (POS)',
                    'sales.discount.override' => 'Aplicar descuentos sobre el límite',
                    'sales.void' => 'Anular ventas',
                    'sales.collect' => 'Registrar cobros',
                    'sales.all_branches' => 'Vender y abrir caja en todas las sucursales',
                ],
            ],
            'billing' => [
                'label' => 'Facturación electrónica',
                'permissions' => [
                    'billing.view' => 'Ver comprobantes',
                    'billing.issue' => 'Emitir y enviar comprobantes',
                    'billing.retry' => 'Reintentar envíos',
                    'billing.correct' => 'Corregir comprobantes rechazados',
                    'billing.credit_note' => 'Emitir notas de crédito',
                    'billing.debit_note' => 'Emitir notas de débito',
                    'billing.void' => 'Anular comprobantes (baja o resumen)',
                    'billing.guides' => 'Emitir guías de remisión',
                    'billing.series.choose' => 'Elegir serie al emitir',
                ],
            ],
            'catalog' => [
                'label' => 'Productos',
                'permissions' => [
                    'products.view' => 'Ver productos',
                    'products.manage' => 'Crear y editar productos y categorías',
                    'products.prices' => 'Modificar precios',
                ],
            ],
            'customers' => [
                'label' => 'Clientes',
                'permissions' => [
                    'customers.view' => 'Ver clientes',
                    'customers.manage' => 'Crear y editar clientes',
                ],
            ],
            'inventory' => [
                'label' => 'Inventario',
                'permissions' => [
                    'inventory.view' => 'Ver stock y kardex',
                    'inventory.adjust' => 'Registrar ajustes de inventario',
                    'inventory.approve' => 'Aprobar ajustes de inventario',
                    'inventory.transfer' => 'Transferir entre almacenes',
                    'inventory.warehouses' => 'Administrar almacenes',
                ],
            ],
            'cash' => [
                'label' => 'Caja',
                'permissions' => [
                    'cash.open' => 'Abrir y operar su caja',
                    'cash.movements' => 'Registrar ingresos y egresos manuales',
                    'cash.close.any' => 'Cerrar cajas de otros usuarios',
                    'cash.view.all' => 'Ver todas las sesiones de caja',
                ],
            ],
            'reports' => [
                'label' => 'Reportes',
                'permissions' => [
                    'reports.view' => 'Ver reportes',
                    'reports.export' => 'Exportar reportes',
                ],
            ],
            'admin' => [
                'label' => 'Administración',
                'permissions' => [
                    'users.manage' => 'Administrar usuarios',
                    'roles.manage' => 'Administrar roles y permisos',
                    'activity.view' => 'Ver historial de actividad',
                ],
            ],
            'settings' => [
                'label' => 'Configuración',
                'permissions' => [
                    'settings.view' => 'Ver configuración',
                    'settings.company.manage' => 'Editar datos de empresa, sucursales y series',
                    'settings.preferences' => 'Editar preferencias de operación y medios de pago',
                    'settings.integration.manage' => 'Configurar la integración con la API SUNAT',
                    'settings.integration.rotate' => 'Regenerar credenciales de la API',
                ],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $all = [];

        foreach (self::groups() as $group) {
            array_push($all, ...array_keys($group['permissions']));
        }

        return $all;
    }
}
