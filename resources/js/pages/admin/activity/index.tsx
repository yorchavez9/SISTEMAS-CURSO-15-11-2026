import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { PageHeader } from '@/components/shared/page-header';
import { DataTable, visitList } from '@/components/tables/data-table';
import { DataTableColumnHeader } from '@/components/tables/data-table-column-header';
import { Badge } from '@/components/ui/badge';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/dates';
import admin from '@/routes/admin';
import type { ActivityRow } from '@/types/admin';
import type { ListQuery, Paginated } from '@/types';

type Props = {
    activities: Paginated<ActivityRow>;
    query: ListQuery;
    logs: string[];
};

const ONLY = ['activities', 'query'];

export default function ActivityIndex({ activities, query, logs }: Props) {
    const columns: ColumnDef<ActivityRow>[] = [
        {
            accessorKey: 'created_at',
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Fecha"
                    sortKey="created_at"
                />
            ),
            cell: ({ row }) => (
                <span className="text-sm whitespace-nowrap tabular-nums">
                    {formatDateTime(row.original.created_at)}
                </span>
            ),
        },
        {
            accessorKey: 'description',
            header: 'Actividad',
            cell: ({ row }) => (
                <div className="flex flex-wrap items-center gap-2">
                    {row.original.log && (
                        <Badge variant="secondary" className="capitalize">
                            {row.original.log}
                        </Badge>
                    )}
                    <span>{row.original.description}</span>
                </div>
            ),
        },
        {
            accessorKey: 'causer',
            header: 'Usuario',
            cell: ({ row }) => (
                <span className="text-sm">
                    {row.original.causer ?? (
                        <span className="text-muted-foreground">Sistema</span>
                    )}
                </span>
            ),
        },
        {
            id: 'details',
            header: () => <span className="sr-only">Detalle</span>,
            cell: ({ row }) =>
                Object.keys(row.original.properties).length > 0 && (
                    <div className="flex justify-end">
                        <Popover>
                            <PopoverTrigger asChild>
                                <Button variant="ghost" size="sm">
                                    Detalle
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent align="end" className="w-80">
                                <pre className="max-h-64 overflow-auto text-xs whitespace-pre-wrap">
                                    {JSON.stringify(
                                        row.original.properties,
                                        null,
                                        2,
                                    )}
                                </pre>
                            </PopoverContent>
                        </Popover>
                    </div>
                ),
        },
    ];

    return (
        <>
            <Head title="Actividad" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Historial de actividad"
                    description="Acciones relevantes realizadas en esta empresa: accesos, usuarios, roles y, más adelante, ventas y comprobantes."
                />
                <DataTable
                    columns={columns}
                    paginator={activities}
                    query={query}
                    only={ONLY}
                    searchPlaceholder="Buscar en la descripción…"
                    emptyTitle="Sin actividad registrada"
                    toolbar={
                        <Select
                            value={String(query.log ?? 'todos')}
                            onValueChange={(value) =>
                                visitList(
                                    query,
                                    {
                                        log:
                                            value === 'todos'
                                                ? undefined
                                                : value,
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
                                <SelectItem value="todos">
                                    Todas las categorías
                                </SelectItem>
                                {logs.map((log) => (
                                    <SelectItem
                                        key={log}
                                        value={log}
                                        className="capitalize"
                                    >
                                        {log}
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

ActivityIndex.layout = {
    breadcrumbs: [
        { title: 'Administración', href: admin.activity.index() },
        { title: 'Actividad', href: admin.activity.index() },
    ],
};
