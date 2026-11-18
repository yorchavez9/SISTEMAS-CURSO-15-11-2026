import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ShoppingCart } from 'lucide-react';
import {
    DocumentStatusBadge,
    SaleStatusBadge,
} from '@/components/sales/sale-badges';
import { Can } from '@/components/shared/can';
import { Money } from '@/components/shared/money';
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
import sales from '@/routes/sales';
import type { ListQuery, Paginated, SaleRow } from '@/types';
import { DatePicker } from '@/components/shared/date-picker';

const ONLY = ['sales', 'query'];
const ALL = 'todos';

export default function SalesIndex({
    sales: paginator,
    query,
    kinds,
}: {
    sales: Paginated<SaleRow>;
    query: ListQuery;
    kinds: { value: string; label: string }[];
}) {
    const filter = (changes: Record<string, string | undefined>) =>
        visitList(query, { ...changes, page: undefined }, ONLY);

    const columns: ColumnDef<SaleRow>[] = [
        {
            accessorKey: 'code',
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Venta"
                    sortKey="sale_number"
                />
            ),
            cell: ({ row }) => (
                <div>
                    <Link
                        href={sales.show(row.original.id)}
                        className="font-mono font-medium hover:underline"
                    >
                        {row.original.code}
                    </Link>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {formatDateTime(row.original.issued_at)}
                    </div>
                </div>
            ),
        },
        {
            id: 'document',
            meta: { hideBelow: 'md', label: 'Comprobante' },
            header: 'Comprobante',
            cell: ({ row }) => (
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="secondary">
                        {row.original.document_kind_label}
                    </Badge>
                    {row.original.status === 'completada' && (
                        <DocumentStatusBadge
                            status={row.original.document_status}
                        />
                    )}
                </div>
            ),
        },
        {
            id: 'customer',
            meta: { hideBelow: 'lg', label: 'Cliente' },
            header: 'Cliente',
            cell: ({ row }) => (
                <div className="min-w-0">
                    <div className="max-w-64 truncate">
                        {row.original.customer}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.original.customer_document}
                    </div>
                </div>
            ),
        },
        {
            accessorKey: 'seller',
            header: 'Vendedor',
            meta: { hideBelow: 'xl' },
        },
        {
            accessorKey: 'total',
            meta: { hideBelow: 'sm', label: 'Total' },
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Total"
                    sortKey="total"
                    className="justify-end"
                />
            ),
            cell: ({ row }) => (
                <div className="text-right">
                    <Money
                        amount={row.original.total}
                        className="font-medium"
                    />
                    {row.original.status === 'completada' &&
                        Number(row.original.balance) > 0 && (
                            <div className="text-xs text-muted-foreground">
                                Saldo <Money amount={row.original.balance} />
                            </div>
                        )}
                </div>
            ),
        },
        {
            id: 'status',
            meta: { hideBelow: null, label: 'Estado' },
            header: 'Estado',
            cell: ({ row }) => (
                <SaleStatusBadge
                    status={row.original.status}
                    paymentStatus={row.original.payment_status}
                />
            ),
        },
    ];

    return (
        <>
            <Head title="Ventas" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Ventas"
                    description="Historial de ventas, cobros pendientes y anulaciones."
                    actions={
                        <Can permission="sales.create">
                            <Button asChild>
                                <Link href={sales.pos()}>
                                    <ShoppingCart /> Punto de venta
                                </Link>
                            </Button>
                        </Can>
                    }
                />
                <DataTable
                    columns={columns}
                    paginator={paginator}
                    query={query}
                    only={ONLY}
                    searchPlaceholder="N.º de venta, cliente o documento…"
                    emptyTitle="No hay ventas"
                    emptyDescription="Las ventas del punto de venta aparecerán aquí."
                    toolbar={
                        <>
                            <Select
                                value={String(query.kind ?? ALL)}
                                onValueChange={(v) =>
                                    filter({ kind: v === ALL ? undefined : v })
                                }
                            >
                                <SelectTrigger
                                    className="w-40"
                                    aria-label="Filtrar por comprobante"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>
                                        Todos los tipos
                                    </SelectItem>
                                    {kinds.map((k) => (
                                        <SelectItem
                                            key={k.value}
                                            value={k.value}
                                        >
                                            {k.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select
                                value={String(query.payment ?? ALL)}
                                onValueChange={(v) =>
                                    filter({
                                        payment: v === ALL ? undefined : v,
                                    })
                                }
                            >
                                <SelectTrigger
                                    className="w-40"
                                    aria-label="Filtrar por cobro"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>
                                        Todos los cobros
                                    </SelectItem>
                                    <SelectItem value="por_cobrar">
                                        Por cobrar
                                    </SelectItem>
                                    <SelectItem value="pagada">
                                        Pagadas
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <Select
                                value={String(query.status ?? ALL)}
                                onValueChange={(v) =>
                                    filter({
                                        status: v === ALL ? undefined : v,
                                    })
                                }
                            >
                                <SelectTrigger
                                    className="w-36"
                                    aria-label="Filtrar por estado"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>Todas</SelectItem>
                                    <SelectItem value="completada">
                                        Completadas
                                    </SelectItem>
                                    <SelectItem value="anulada">
                                        Anuladas
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <DatePicker
                                clearable
                                aria-label="Desde"
                                className="w-40"
                                value={String(query.from ?? '')}
                                onChange={(value) =>
                                    filter({
                                        from: value || undefined,
                                    })
                                }
                            />
                            <DatePicker
                                clearable
                                aria-label="Hasta"
                                className="w-40"
                                value={String(query.to ?? '')}
                                onChange={(value) =>
                                    filter({ to: value || undefined })
                                }
                            />
                        </>
                    }
                />
            </div>
        </>
    );
}

SalesIndex.layout = {
    breadcrumbs: [{ title: 'Ventas', href: sales.index() }],
};
