import { Head, Link, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { AlertTriangle, History, LoaderCircle, Pencil } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import { DataTable, visitList } from '@/components/tables/data-table';
import { DataTableColumnHeader } from '@/components/tables/data-table-column-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { formatQuantity } from '@/lib/quantity';
import inventory from '@/routes/inventory';
import type { ListQuery, Option, Paginated, StockRow } from '@/types';

type Props = {
    stocks: Paginated<StockRow>;
    query: ListQuery;
    warehouses: Option[];
    categories: Option[];
    totals: { value: string; low: number };
};

const ONLY = ['stocks', 'query', 'totals'];

function MinStockDialog({
    stock,
    onClose,
}: {
    stock: StockRow;
    onClose: () => void;
}) {
    const form = useForm({ min_stock: String(Number(stock.min_stock)) });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(inventory.stock.min.url(stock.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-sm">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Stock mínimo</DialogTitle>
                        <DialogDescription>
                            {stock.name} en {stock.warehouse}. Por debajo de
                            este valor se marca como «bajo mínimo».
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="min_stock">Cantidad mínima</Label>
                        <Input
                            id="min_stock"
                            type="number"
                            min={0}
                            step="any"
                            value={form.data.min_stock}
                            onChange={(e) =>
                                form.setData('min_stock', e.target.value)
                            }
                            autoFocus
                            className="tabular-nums"
                        />
                        <InputError message={form.errors.min_stock} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <LoaderCircle className="size-4 animate-spin" />
                            )}
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function StockPage({
    stocks,
    query,
    warehouses,
    categories,
    totals,
}: Props) {
    const [editing, setEditing] = useState<StockRow | null>(null);

    const columns: ColumnDef<StockRow>[] = [
        {
            accessorKey: 'name',
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Producto"
                    sortKey="name"
                />
            ),
            cell: ({ row }) => (
                <div>
                    <div className="font-medium">{row.original.name}</div>
                    <div className="font-mono text-xs text-muted-foreground">
                        {row.original.code}
                    </div>
                </div>
            ),
        },
        { accessorKey: 'warehouse', header: 'Almacén' },
        {
            accessorKey: 'quantity',
            header: ({ table }) => (
                <div className="text-right">
                    <DataTableColumnHeader
                        table={table}
                        title="Stock"
                        sortKey="quantity"
                    />
                </div>
            ),
            cell: ({ row }) => (
                <div className="flex items-center justify-end gap-2 tabular-nums">
                    {row.original.low && (
                        <StatusBadge tone="warning">
                            <AlertTriangle /> Bajo mínimo
                        </StatusBadge>
                    )}
                    <span
                        className={
                            Number(row.original.quantity) < 0
                                ? 'font-medium text-destructive'
                                : 'font-medium'
                        }
                    >
                        {formatQuantity(row.original.quantity)}
                    </span>
                </div>
            ),
        },
        {
            accessorKey: 'min_stock',
            header: () => <div className="text-right">Mínimo</div>,
            cell: ({ row }) => (
                <div className="text-right text-muted-foreground tabular-nums">
                    {Number(row.original.min_stock) > 0
                        ? formatQuantity(row.original.min_stock)
                        : '—'}
                </div>
            ),
        },
        {
            accessorKey: 'avg_cost',
            header: () => <div className="text-right">Costo prom.</div>,
            cell: ({ row }) => (
                <Money
                    amount={row.original.avg_cost}
                    className="block text-muted-foreground"
                />
            ),
        },
        {
            accessorKey: 'value',
            header: ({ table }) => (
                <div className="text-right">
                    <DataTableColumnHeader
                        table={table}
                        title="Valorizado"
                        sortKey="value"
                    />
                </div>
            ),
            cell: ({ row }) => (
                <Money amount={row.original.value} className="block" />
            ),
        },
        {
            id: 'actions',
            header: () => <span className="sr-only">Acciones</span>,
            cell: ({ row }) => (
                <div className="flex justify-end gap-1">
                    <Button variant="ghost" size="icon" asChild>
                        <Link
                            href={inventory.kardex({
                                query: { product: row.original.product_id },
                            })}
                            aria-label={`Kardex de ${row.original.name}`}
                        >
                            <History />
                        </Link>
                    </Button>
                    <Can permission="inventory.adjust">
                        <Button
                            variant="ghost"
                            size="icon"
                            onClick={() => setEditing(row.original)}
                            aria-label={`Stock mínimo de ${row.original.name}`}
                        >
                            <Pencil />
                        </Button>
                    </Can>
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Stock" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Stock"
                    description="Existencias por almacén, valorizadas al costo promedio ponderado."
                    actions={
                        <Can permission="inventory.adjust">
                            <Button asChild>
                                <Link href={inventory.adjustments.create()}>
                                    Registrar entrada o salida
                                </Link>
                            </Button>
                        </Can>
                    }
                />
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-normal text-muted-foreground">
                                Inventario valorizado
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Money
                                amount={totals.value}
                                className="text-2xl font-semibold"
                            />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-normal text-muted-foreground">
                                Productos bajo mínimo
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-2xl font-semibold tabular-nums">
                            {totals.low}
                        </CardContent>
                    </Card>
                </div>
                <DataTable
                    columns={columns}
                    paginator={stocks}
                    query={query}
                    only={ONLY}
                    searchPlaceholder="Buscar producto…"
                    emptyTitle="No hay stock registrado"
                    emptyDescription="El stock aparece al aprobar una entrada (por ejemplo, el inventario inicial)."
                    toolbar={
                        <>
                            <Select
                                value={String(query.warehouse ?? 'todos')}
                                onValueChange={(v) =>
                                    visitList(
                                        query,
                                        {
                                            warehouse:
                                                v === 'todos' ? undefined : v,
                                            page: undefined,
                                        },
                                        ONLY,
                                    )
                                }
                            >
                                <SelectTrigger
                                    className="w-44"
                                    aria-label="Filtrar por almacén"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">
                                        Todos los almacenes
                                    </SelectItem>
                                    {warehouses.map((w) => (
                                        <SelectItem
                                            key={w.id}
                                            value={String(w.id)}
                                        >
                                            {w.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select
                                value={String(query.category ?? 'todas')}
                                onValueChange={(v) =>
                                    visitList(
                                        query,
                                        {
                                            category:
                                                v === 'todas' ? undefined : v,
                                            page: undefined,
                                        },
                                        ONLY,
                                    )
                                }
                            >
                                <SelectTrigger
                                    className="w-44"
                                    aria-label="Filtrar por categoría"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todas">
                                        Todas las categorías
                                    </SelectItem>
                                    {categories.map((c) => (
                                        <SelectItem
                                            key={c.id}
                                            value={String(c.id)}
                                        >
                                            {c.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <label className="flex items-center gap-2 text-sm">
                                <Switch
                                    checked={query.low === '1'}
                                    onCheckedChange={(on) =>
                                        visitList(
                                            query,
                                            {
                                                low: on ? '1' : undefined,
                                                page: undefined,
                                            },
                                            ONLY,
                                        )
                                    }
                                />
                                Solo bajo mínimo
                            </label>
                        </>
                    }
                />
            </div>
            {editing && (
                <MinStockDialog
                    stock={editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

StockPage.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Stock', href: inventory.stock.index() },
    ],
};
