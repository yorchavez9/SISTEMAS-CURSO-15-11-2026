import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import { InventoryStatusBadge } from '@/components/inventory/inventory-status-badge';
import { Can } from '@/components/shared/can';
import { PageHeader } from '@/components/shared/page-header';
import { DataTable, visitList } from '@/components/tables/data-table';
import { DataTableColumnHeader } from '@/components/tables/data-table-column-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/dates';
import inventory from '@/routes/inventory';
import type { AdjustmentRow, ListQuery, Paginated } from '@/types';

const ONLY = ['adjustments', 'query'];

export default function AdjustmentsIndex({
    adjustments,
    query,
}: {
    adjustments: Paginated<AdjustmentRow>;
    query: ListQuery;
}) {
    const columns: ColumnDef<AdjustmentRow>[] = [
        {
            accessorKey: 'code',
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Número"
                    sortKey="number"
                />
            ),
            cell: ({ row }) => (
                <Link
                    href={inventory.adjustments.show(row.original.id)}
                    className="font-mono font-medium hover:underline"
                >
                    {row.original.code}
                </Link>
            ),
        },
        {
            id: 'kind',
            header: 'Tipo',
            cell: ({ row }) => (
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="secondary">{row.original.kind_label}</Badge>
                    <span className="text-sm text-muted-foreground">
                        {row.original.reason}
                    </span>
                </div>
            ),
        },
        { accessorKey: 'warehouse', header: 'Almacén' },
        {
            accessorKey: 'items_count',
            header: () => <div className="text-right">Productos</div>,
            cell: ({ row }) => (
                <div className="text-right tabular-nums">
                    {row.original.items_count}
                </div>
            ),
        },
        {
            id: 'status',
            header: 'Estado',
            cell: ({ row }) => (
                <InventoryStatusBadge status={row.original.status} />
            ),
        },
        {
            id: 'created',
            header: 'Registrado',
            cell: ({ row }) => (
                <div className="text-sm">
                    <div className="tabular-nums">
                        {formatDateTime(row.original.created_at)}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.original.creator}
                    </div>
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Ajustes de inventario" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Ajustes de inventario"
                    description="Entradas, salidas y conteos físicos. El stock cambia al aprobarlos."
                    actions={
                        <Can permission="inventory.adjust">
                            <Button asChild>
                                <Link href={inventory.adjustments.create()}>
                                    <Plus /> Nuevo ajuste
                                </Link>
                            </Button>
                        </Can>
                    }
                />
                <DataTable
                    columns={columns}
                    paginator={adjustments}
                    query={query}
                    only={ONLY}
                    searchPlaceholder="Buscar en observaciones…"
                    emptyTitle="No hay ajustes"
                    emptyDescription="Empieza registrando el inventario inicial de tus productos."
                    toolbar={
                        <>
                            <Select
                                value={String(query.kind ?? 'todos')}
                                onValueChange={(v) =>
                                    visitList(
                                        query,
                                        {
                                            kind: v === 'todos' ? undefined : v,
                                            page: undefined,
                                        },
                                        ONLY,
                                    )
                                }
                            >
                                <SelectTrigger
                                    className="w-40"
                                    aria-label="Filtrar por tipo"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">
                                        Todos los tipos
                                    </SelectItem>
                                    <SelectItem value="entrada">
                                        Entradas
                                    </SelectItem>
                                    <SelectItem value="salida">
                                        Salidas
                                    </SelectItem>
                                    <SelectItem value="conteo">
                                        Conteos
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <Select
                                value={String(query.status ?? 'todos')}
                                onValueChange={(v) =>
                                    visitList(
                                        query,
                                        {
                                            status:
                                                v === 'todos' ? undefined : v,
                                            page: undefined,
                                        },
                                        ONLY,
                                    )
                                }
                            >
                                <SelectTrigger
                                    className="w-40"
                                    aria-label="Filtrar por estado"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">
                                        Todos los estados
                                    </SelectItem>
                                    <SelectItem value="borrador">
                                        Pendientes
                                    </SelectItem>
                                    <SelectItem value="aprobado">
                                        Aprobados
                                    </SelectItem>
                                    <SelectItem value="anulado">
                                        Anulados
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </>
                    }
                />
            </div>
        </>
    );
}

AdjustmentsIndex.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Ajustes', href: inventory.adjustments.index() },
    ],
};
