import {
    ArrowLeftRight,
    ChartColumn,
    FileCheck2,
    FileX2,
    SearchCheck,
    HandCoins,
    Receipt,
    ShoppingCart,
    Wallet,
    Boxes,
    ClipboardList,
    Contact,
    FolderTree,
    History,
    LayoutGrid,
    ListTree,
    Package,
    Settings2,
    ShieldCheck,
    Tags,
    Users,
    Warehouse,
} from 'lucide-react';
import { dashboard } from '@/routes';
import admin from '@/routes/admin';
import categories from '@/routes/categories';
import configuration from '@/routes/configuration';
import customers from '@/routes/customers';
import inventory from '@/routes/inventory';
import priceLists from '@/routes/price-lists';
import products from '@/routes/products';
import billing from '@/routes/billing';
import cash from '@/routes/cash';
import reports from '@/routes/reports';
import sales from '@/routes/sales';
import type { NavGroup } from '@/types';

/**
 * Navegación principal agrupada por módulo (docs/analisis/09 §Navegación).
 * Cada módulo agrega aquí sus entradas cuando se implementa. Un ítem con
 * `permission` solo se muestra si el usuario lo tiene (el backend también
 * lo exige). Los grupos sin ítems visibles no se muestran.
 */
export const mainNavigation: NavGroup[] = [
    {
        label: 'Inicio',
        items: [
            {
                title: 'Panel',
                href: dashboard(),
                icon: LayoutGrid,
            },
            {
                title: 'Reportes',
                href: reports.index(),
                icon: ChartColumn,
                permission: 'reports.view',
            },
        ],
    },
    {
        label: 'Ventas',
        items: [
            {
                title: 'Punto de venta',
                href: sales.pos(),
                icon: ShoppingCart,
                permission: 'sales.create',
            },
            {
                title: 'Ventas',
                href: sales.index(),
                icon: Receipt,
                permission: 'sales.view',
            },
            {
                title: 'Cuentas por cobrar',
                href: sales.index({ query: { payment: 'por_cobrar' } }),
                icon: HandCoins,
                permission: 'sales.collect',
            },
            {
                title: 'Comprobantes',
                href: billing.index(),
                icon: FileCheck2,
                permission: 'billing.view',
            },
            {
                title: 'Bajas y resúmenes',
                href: billing.batches.index(),
                icon: FileX2,
                permission: 'billing.view',
            },
            {
                title: 'Verificar comprobantes',
                href: billing.verify.index(),
                icon: SearchCheck,
                permission: 'billing.view',
            },
            {
                title: 'Caja',
                href: cash.index(),
                icon: Wallet,
                permission: 'cash.open',
            },
        ],
    },
    {
        label: 'Catálogo',
        items: [
            {
                title: 'Productos',
                href: products.index(),
                icon: Package,
                permission: 'products.view',
            },
            {
                title: 'Categorías',
                href: categories.index(),
                icon: FolderTree,
                permission: 'products.manage',
            },
            {
                title: 'Listas de precios',
                href: priceLists.index(),
                icon: Tags,
                permission: 'products.prices',
            },
        ],
    },
    {
        label: 'Clientes',
        items: [
            {
                title: 'Clientes',
                href: customers.index(),
                icon: Contact,
                permission: 'customers.view',
            },
        ],
    },
    {
        label: 'Inventario',
        items: [
            {
                title: 'Stock',
                href: inventory.stock.index(),
                icon: Boxes,
                permission: 'inventory.view',
            },
            {
                title: 'Kardex',
                href: inventory.kardex(),
                icon: ListTree,
                permission: 'inventory.view',
            },
            {
                title: 'Ajustes',
                href: inventory.adjustments.index(),
                icon: ClipboardList,
                permission: 'inventory.view',
            },
            {
                title: 'Transferencias',
                href: inventory.transfers.index(),
                icon: ArrowLeftRight,
                permission: 'inventory.view',
            },
            {
                title: 'Almacenes',
                href: inventory.warehouses.index(),
                icon: Warehouse,
                permission: 'inventory.warehouses',
            },
        ],
    },
    {
        label: 'Administración',
        items: [
            {
                title: 'Usuarios',
                href: admin.users.index(),
                icon: Users,
                permission: 'users.manage',
            },
            {
                title: 'Roles y permisos',
                href: admin.roles.index(),
                icon: ShieldCheck,
                permission: 'roles.manage',
            },
            {
                title: 'Actividad',
                href: admin.activity.index(),
                icon: History,
                permission: 'activity.view',
            },
        ],
    },
    {
        label: 'Configuración',
        items: [
            {
                title: 'Empresa y API SUNAT',
                href: configuration.index(),
                icon: Settings2,
                permission: 'settings.view',
            },
        ],
    },
];
