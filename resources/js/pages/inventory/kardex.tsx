import { Head, router } from '@inertiajs/react';
import { History } from 'lucide-react';
import { ProductPicker } from '@/components/inventory/product-picker';
import { EmptyState } from '@/components/shared/empty-state';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { DataTablePagination } from '@/components/tables/data-table-pagination';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/dates';
import { formatQuantity } from '@/lib/quantity';
import { cn } from '@/lib/utils';
import inventory from '@/routes/inventory';
import type { KardexRow, Option, Paginated } from '@/types';
import { DatePicker } from '@/components/shared/date-picker';

type Props = {
    product: { id: number; code: string; name: string; unit: string } | null;
    movements: Paginated<KardexRow> | null;
    warehouses: Option[];
    filters: {
        warehouse: number | null;
        from: string | null;
        to: string | null;
    };
};

export default function KardexPage({
    product,
    movements,
    warehouses,
    filters,
}: Props) {
    const visit = (
        changes: Record<string, string | number | null | undefined>,
    ) => {
        const params: Record<string, string | number> = {};
        const merged = {
            product: product?.id,
            warehouse: filters.warehouse,
            from: filters.from,
            to: filters.to,
            ...changes,
        };

        Object.entries(merged).forEach(([key, value]) => {
            if (value !== null && value !== undefined && value !== '') {
                params[key] = value;
            }
        });

        router.get(inventory.kardex.url(), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title="Kardex" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={product ? `Kardex · ${product.name}` : 'Kardex'}
                    description={
                        product
                            ? `Código ${product.code} · unidad ${product.unit}. Movimientos del más reciente al más antiguo, con el saldo después de cada uno.`
                            : 'Elige un producto para ver todos sus movimientos de inventario.'
                    }
                />

                <div className="flex flex-wrap items-end gap-3">
                    <ProductPicker
                        label={product ? 'Cambiar producto' : 'Elegir producto'}
                        onPick={(p) =>
                            visit({ product: p.id, page: undefined })
                        }
                    />
                    <div className="grid gap-1">
                        <Label
                            htmlFor="warehouse"
                            className="text-xs text-muted-foreground"
                        >
                            Almacén
                        </Label>
                        <Select
                            value={
                                filters.warehouse
                                    ? String(filters.warehouse)
                                    : 'todos'
                            }
                            onValueChange={(v) =>
                                visit({ warehouse: v === 'todos' ? null : v })
                            }
                        >
                            <SelectTrigger id="warehouse" className="w-44">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="todos">Todos</SelectItem>
                                {warehouses.map((w) => (
                                    <SelectItem key={w.id} value={String(w.id)}>
                                        {w.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1">
                        <Label
                            htmlFor="from"
                            className="text-xs text-muted-foreground"
                        >
                            Desde
                        </Label>
                        <DatePicker
                            clearable
                            id="from"
                            value={filters.from ?? ''}
                            onChange={(value) => visit({ from: value })}
                            className="w-40"
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label
                            htmlFor="to"
                            className="text-xs text-muted-foreground"
                        >
                            Hasta
                        </Label>
                        <DatePicker
                            clearable
                            id="to"
                            value={filters.to ?? ''}
                            onChange={(value) => visit({ to: value })}
                            className="w-40"
                        />
                    </div>
                </div>

                {!product || !movements ? (
                    <EmptyState
                        icon={History}
                        title="Elige un producto"
                        description="Busca por código, nombre o código de barras."
                    />
                ) : movements.data.length === 0 ? (
                    <EmptyState
                        title="Sin movimientos"
                        description="Este producto no tiene movimientos con los filtros elegidos."
                    />
                ) : (
                    <>
                        <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Movimiento</TableHead>
                                        <TableHead>Almacén</TableHead>
                                        <TableHead className="text-right">
                                            Cantidad
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Costo unit.
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Saldo
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Costo prom.
                                        </TableHead>
                                        <TableHead className="hidden lg:table-cell">
                                            Usuario
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {movements.data.map((m) => (
                                        <TableRow key={m.id}>
                                            <TableCell className="whitespace-nowrap tabular-nums">
                                                {formatDateTime(m.occurred_at)}
                                            </TableCell>
                                            <TableCell>
                                                <div>{m.type_label}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {[m.source, m.notes]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </div>
                                            </TableCell>
                                            <TableCell>{m.warehouse}</TableCell>
                                            <TableCell
                                                className={cn(
                                                    'text-right font-medium tabular-nums',
                                                    Number(m.quantity) < 0
                                                        ? 'text-destructive'
                                                        : 'text-success',
                                                )}
                                            >
                                                {Number(m.quantity) > 0
                                                    ? '+'
                                                    : ''}
                                                {formatQuantity(m.quantity)}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Money amount={m.unit_cost} />
                                            </TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">
                                                {formatQuantity(
                                                    m.balance_quantity,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Money
                                                    amount={m.balance_avg_cost}
                                                />
                                            </TableCell>
                                            <TableCell className="hidden lg:table-cell">
                                                {m.user ?? 'Sistema'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <DataTablePagination
                            paginator={movements}
                            perPage={movements.per_page}
                            onChange={(changes) =>
                                visit({
                                    page: changes.page,
                                    per_page:
                                        changes.per_page ?? movements.per_page,
                                })
                            }
                        />
                    </>
                )}
            </div>
        </>
    );
}

KardexPage.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Kardex', href: inventory.kardex() },
    ],
};
