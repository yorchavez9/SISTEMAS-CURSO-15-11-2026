import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { CalendarClock } from 'lucide-react';
import { ElectronicStatusBadge } from '@/components/billing/electronic-status-badge';
import { PageHeader } from '@/components/shared/page-header';
import { DataTable, visitList } from '@/components/tables/data-table';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/dates';
import billing from '@/routes/billing';
import type { ListQuery, Paginated } from '@/types';

type BatchRow = {
    id: number;
    code: string;
    kind: string;
    kind_label: string;
    reference_date: string;
    ticket: string | null;
    items_count: number;
    status: string;
    status_label: string;
    created_at: string | null;
};

const ONLY = ['batches', 'query', 'pendingSummaryDates'];
const ALL = 'todos';
const dmy = (date: string) => date.split('-').reverse().join('/');

export default function BatchesIndex({
    batches,
    query,
    kinds,
    pendingSummaryDates,
    can,
}: {
    batches: Paginated<BatchRow>;
    query: ListQuery;
    kinds: { value: string; label: string }[];
    pendingSummaryDates: { date: string; count: number }[];
    can: { summary: boolean };
}) {
    const columns: ColumnDef<BatchRow>[] = [
        {
            accessorKey: 'code',
            header: 'Lote',
            cell: ({ row }) => (
                <div>
                    <Link
                        href={billing.batches.show(row.original.id)}
                        className="font-mono font-medium hover:underline"
                    >
                        {row.original.code}
                    </Link>
                    <div className="text-xs text-muted-foreground">
                        {row.original.kind_label}
                    </div>
                </div>
            ),
        },
        {
            id: 'date',
            header: 'Fecha de los comprobantes',
            cell: ({ row }) => (
                <span className="tabular-nums">
                    {dmy(row.original.reference_date)}
                </span>
            ),
        },
        {
            accessorKey: 'items_count',
            header: () => <div className="text-right">Comprobantes</div>,
            cell: ({ row }) => (
                <div className="text-right tabular-nums">
                    {row.original.items_count}
                </div>
            ),
        },
        {
            id: 'ticket',
            header: 'Ticket',
            cell: ({ row }) => (
                <span className="font-mono text-xs">
                    {row.original.ticket ?? '—'}
                </span>
            ),
        },
        {
            id: 'status',
            header: 'Estado',
            cell: ({ row }) => (
                <ElectronicStatusBadge
                    status={row.original.status}
                    label={row.original.status_label}
                />
            ),
        },
        {
            id: 'created',
            header: 'Creado',
            cell: ({ row }) => (
                <span className="text-sm tabular-nums">
                    {formatDateTime(row.original.created_at)}
                </span>
            ),
        },
    ];

    return (
        <>
            <Head title="Bajas y resúmenes" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Bajas y resúmenes"
                    description="Comunicaciones de baja (RA), resúmenes de anulación y resúmenes diarios de boletas (RC). Se siguen por ticket hasta la respuesta de SUNAT."
                />

                {pendingSummaryDates.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <CalendarClock className="size-4" /> Boletas
                                pendientes de resumen
                            </CardTitle>
                            <CardDescription>
                                Boletas registradas «solo registro» que aún no
                                se enviaron a SUNAT.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-wrap gap-2">
                            {pendingSummaryDates.map((p) => (
                                <div
                                    key={p.date}
                                    className="flex items-center gap-3 rounded-lg bg-muted/40 px-3 py-2 text-sm"
                                >
                                    <span>
                                        {dmy(p.date)} · {p.count} boleta(s)
                                    </span>
                                    {can.summary && (
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                router.post(
                                                    billing.batches.summary.url(),
                                                    { date: p.date },
                                                )
                                            }
                                        >
                                            Enviar resumen
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <DataTable
                    columns={columns}
                    paginator={batches}
                    query={query}
                    only={ONLY}
                    searchable={false}
                    emptyTitle="Sin bajas ni resúmenes"
                    emptyDescription="Aparecerán al anular comprobantes aceptados o al enviar boletas por resumen."
                    toolbar={
                        <Select
                            value={String(query.kind ?? ALL)}
                            onValueChange={(v) =>
                                visitList(
                                    query,
                                    {
                                        kind: v === ALL ? undefined : v,
                                        page: undefined,
                                    },
                                    ONLY,
                                )
                            }
                        >
                            <SelectTrigger
                                className="w-64"
                                aria-label="Filtrar por tipo"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    Todos los tipos
                                </SelectItem>
                                {kinds.map((k) => (
                                    <SelectItem key={k.value} value={k.value}>
                                        {k.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    }
                />
            </div>
        </>
    );
}

BatchesIndex.layout = {
    breadcrumbs: [
        { title: 'Bajas y resúmenes', href: billing.batches.index() },
    ],
};
