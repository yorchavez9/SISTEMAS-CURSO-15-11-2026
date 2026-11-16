import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ArrowRight, Plus } from 'lucide-react';
import { InventoryStatusBadge } from '@/components/inventory/inventory-status-badge';
import { Can } from '@/components/shared/can';
import { PageHeader } from '@/components/shared/page-header';
import { DataTable, visitList } from '@/components/tables/data-table';
import { DataTableColumnHeader } from '@/components/tables/data-table-column-header';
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
import type { ListQuery, Paginated, TransferRow } from '@/types';

const ONLY = ['transfers', 'query'];

export default function TransfersIndex({
    transfers,
    query,
}: {
    transfers: Paginated<TransferRow>;
    query: ListQuery;
}) {
    const columns: ColumnDef<TransferRow>[] = [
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
                    href={inventory.transfers.show(row.original.id)}
                    className="font-mono font-medium hover:underline"
                >
                    {row.original.code}
                </Link>
            ),
        },
        {
            id: 'route',
            header: 'Origen → destino',
            cell: ({ row }) => (
                <span className="flex items-center gap-2">
                    {row.original.from}{' '}
                    <ArrowRight
                        className="size-3.5 text-muted-foreground"
                        aria-label="hacia"
                    />{' '}
                    {row.original.to}
                </span>
            ),
        },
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
            header: 'Registrada',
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
            <Head title="Transferencias" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Transferencias entre almacenes"
                    description="El stock sale del origen al enviar y entra al destino al confirmar la recepción."
                    actions={
                        <Can permission="inventory.transfer">
                            <Button asChild>
                                <Link href={inventory.transfers.create()}>
                                    <Plus /> Nueva transferencia
                                </Link>
                            </Button>
                        </Can>
                    }
                />
                <DataTable
                    columns={columns}
                    paginator={transfers}
                    query={query}
                    only={ONLY}
                    searchPlaceholder="Buscar en observaciones…"
                    emptyTitle="No hay transferencias"
                    toolbar={
                        <Select
                            value={String(query.status ?? 'todos')}
                            onValueChange={(v) =>
                                visitList(
                                    query,
                                    {
                                        status: v === 'todos' ? undefined : v,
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
                                    Borradores
                                </SelectItem>
                                <SelectItem value="enviada">
                                    En tránsito
                                </SelectItem>
                                <SelectItem value="recibida">
                                    Recibidas
                                </SelectItem>
                                <SelectItem value="anulada">
                                    Anuladas
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    }
                />
            </div>
        </>
    );
}

TransfersIndex.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Transferencias', href: inventory.transfers.index() },
    ],
};
