import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { AlertTriangle, Truck } from 'lucide-react';
import { DocumentActionsMenu } from '@/components/billing/document-actions-menu';
import type { DocumentAbilities } from '@/components/billing/document-actions-menu';
import { ElectronicStatusBadge } from '@/components/billing/electronic-status-badge';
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
import billing from '@/routes/billing';
import type { ListQuery, Paginated } from '@/types';
import { DatePicker } from '@/components/shared/date-picker';

type DocumentRow = {
    id: number;
    type: string;
    type_label: string;
    number: string;
    issue_date: string;
    customer: string;
    customer_document: string;
    total: string;
    status: string;
    status_label: string;
    sunat_status: string | null;
    totals_mismatch: boolean;
    send_mode: string;
    can: DocumentAbilities;
    files: { pdf: boolean; xml: boolean; cdr: boolean };
};

const ONLY = ['documents', 'query'];
const ALL = 'todos';

export default function BillingIndex({
    documents,
    query,
    statuses,
    pdfFormats,
}: {
    documents: Paginated<DocumentRow>;
    query: ListQuery;
    statuses: { value: string; label: string }[];
    pdfFormats: Record<string, string>;
}) {
    const filter = (changes: Record<string, string | undefined>) =>
        visitList(query, { ...changes, page: undefined }, ONLY);

    const columns: ColumnDef<DocumentRow>[] = [
        {
            accessorKey: 'number',
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Comprobante"
                    sortKey="number"
                />
            ),
            cell: ({ row }) => (
                <div>
                    <Link
                        href={billing.show(row.original.id)}
                        className="font-mono font-medium hover:underline"
                    >
                        {row.original.number}
                    </Link>
                    <div className="text-xs text-muted-foreground">
                        {row.original.type_label}
                    </div>
                </div>
            ),
        },
        {
            accessorKey: 'issue_date',
            meta: { hideBelow: 'md', label: 'Emisión' },
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Emisión"
                    sortKey="issue_date"
                />
            ),
            cell: ({ row }) => (
                <span className="tabular-nums">
                    {row.original.issue_date.split('-').reverse().join('/')}
                </span>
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
                <div className="flex items-center justify-end gap-1">
                    {row.original.totals_mismatch && (
                        <AlertTriangle
                            className="size-4 text-warning"
                            aria-label="Total distinto al de la API"
                        />
                    )}
                    <Money
                        amount={row.original.total}
                        className="font-medium"
                    />
                </div>
            ),
        },
        {
            id: 'status',
            meta: { hideBelow: null, label: 'Estado' },
            header: 'Estado',
            cell: ({ row }) => (
                <div className="flex flex-wrap items-center gap-2">
                    <ElectronicStatusBadge
                        status={row.original.status}
                        label={row.original.status_label}
                    />
                    {row.original.sunat_status && (
                        <Badge variant="outline" className="font-normal">
                            SUNAT: {row.original.sunat_status}
                        </Badge>
                    )}
                    {row.original.send_mode !== 'automatico' &&
                        row.original.sunat_status === 'pendiente' && (
                            <Badge variant="secondary" className="font-normal">
                                {row.original.send_mode === 'resumen'
                                    ? 'Resumen diario'
                                    : 'Envío manual'}
                            </Badge>
                        )}
                </div>
            ),
        },
        {
            id: 'actions',
            header: () => <span className="sr-only">Acciones</span>,
            cell: ({ row }) => (
                <div className="flex justify-end">
                    <DocumentActionsMenu
                        row={row.original}
                        pdfFormats={pdfFormats}
                    />
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Comprobantes" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Comprobantes electrónicos"
                    description="Facturas, boletas, notas y guías de remisión, con su estado en la API y en SUNAT."
                    actions={
                        <Can permission="billing.guides">
                            <Button asChild>
                                <Link href={billing.guides.create()}>
                                    <Truck /> Nueva guía de remisión
                                </Link>
                            </Button>
                        </Can>
                    }
                />
                <DataTable
                    columns={columns}
                    paginator={documents}
                    query={query}
                    only={ONLY}
                    searchPlaceholder="Serie-número, cliente o documento…"
                    emptyTitle="No hay comprobantes"
                    emptyDescription="Las facturas y boletas del punto de venta aparecerán aquí."
                    toolbar={
                        <>
                            <Select
                                value={String(query.type ?? ALL)}
                                onValueChange={(v) =>
                                    filter({ type: v === ALL ? undefined : v })
                                }
                            >
                                <SelectTrigger
                                    className="w-36"
                                    aria-label="Filtrar por tipo"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>
                                        Todos los tipos
                                    </SelectItem>
                                    <SelectItem value="01">Facturas</SelectItem>
                                    <SelectItem value="03">Boletas</SelectItem>
                                    <SelectItem value="07">
                                        Notas de crédito
                                    </SelectItem>
                                    <SelectItem value="08">
                                        Notas de débito
                                    </SelectItem>
                                    <SelectItem value="09">
                                        Guías de remisión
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
                                    className="w-48"
                                    aria-label="Filtrar por estado"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>
                                        Todos los estados
                                    </SelectItem>
                                    <SelectItem value="con_problemas">
                                        Con problemas
                                    </SelectItem>
                                    <SelectItem value="devolucion_pendiente">
                                        Devoluciones pendientes
                                    </SelectItem>
                                    {statuses.map((s) => (
                                        <SelectItem
                                            key={s.value}
                                            value={s.value}
                                        >
                                            {s.label}
                                        </SelectItem>
                                    ))}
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

BillingIndex.layout = {
    breadcrumbs: [{ title: 'Comprobantes', href: billing.index() }],
};
