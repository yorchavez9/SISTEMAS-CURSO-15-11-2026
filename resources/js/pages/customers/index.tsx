import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { BadgeCheck, MoreHorizontal, UserPlus } from 'lucide-react';
import { Can } from '@/components/shared/can';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import { DataTable, visitList } from '@/components/tables/data-table';
import { DataTableColumnHeader } from '@/components/tables/data-table-column-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useCan } from '@/hooks/use-can';
import customers from '@/routes/customers';
import type {
    CustomerRow,
    DocumentTypeOption,
    ListQuery,
    Paginated,
} from '@/types';

type Props = {
    customers: Paginated<CustomerRow>;
    query: ListQuery;
    documentTypes: DocumentTypeOption[];
};

const ONLY = ['customers', 'query'];

export default function CustomersIndex({
    customers: paginator,
    query,
    documentTypes,
}: Props) {
    const { can } = useCan();

    const columns: ColumnDef<CustomerRow>[] = [
        {
            accessorKey: 'name',
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Cliente"
                    sortKey="name"
                />
            ),
            cell: ({ row }) => (
                <div className="min-w-0">
                    <div className="flex items-center gap-1.5 font-medium">
                        <span className="truncate">{row.original.name}</span>
                        {row.original.verified && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <BadgeCheck
                                        className="size-4 shrink-0 text-info"
                                        aria-label="Verificado en SUNAT/RENIEC"
                                    />
                                </TooltipTrigger>
                                <TooltipContent>
                                    Datos consultados en SUNAT/RENIEC
                                </TooltipContent>
                            </Tooltip>
                        )}
                    </div>
                    {row.original.address && (
                        <div className="truncate text-xs text-muted-foreground">
                            {row.original.address}
                        </div>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'document_number',
            meta: { hideBelow: null, label: 'Documento' },
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Documento"
                    sortKey="document_number"
                />
            ),
            cell: ({ row }) => (
                <span className="flex items-center gap-2">
                    <Badge variant="secondary">
                        {row.original.document_label}
                    </Badge>
                    <span className="font-mono text-sm">
                        {row.original.document_number}
                    </span>
                </span>
            ),
        },
        {
            id: 'contact',
            meta: { hideBelow: 'md', label: 'Contacto' },
            header: 'Contacto',
            cell: ({ row }) => (
                <div className="text-sm">
                    <div>
                        {row.original.email ?? (
                            <span className="text-muted-foreground">—</span>
                        )}
                    </div>
                    {row.original.phone && (
                        <div className="text-xs text-muted-foreground">
                            {row.original.phone}
                        </div>
                    )}
                </div>
            ),
        },
        {
            id: 'status',
            meta: { hideBelow: 'sm', label: 'Estado' },
            header: 'Estado',
            cell: ({ row }) =>
                row.original.is_final_consumer ? (
                    <StatusBadge tone="info">Genérico</StatusBadge>
                ) : (
                    <StatusBadge
                        tone={row.original.is_active ? 'success' : 'neutral'}
                    >
                        {row.original.is_active ? 'Activo' : 'Inactivo'}
                    </StatusBadge>
                ),
        },
        {
            id: 'actions',
            header: () => <span className="sr-only">Acciones</span>,
            cell: ({ row }) =>
                can('customers.manage') && (
                    <div className="flex justify-end">
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Acciones de ${row.original.name}`}
                                >
                                    <MoreHorizontal />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem asChild>
                                    <Link
                                        href={customers.edit(row.original.id)}
                                    >
                                        Editar
                                    </Link>
                                </DropdownMenuItem>
                                {!row.original.is_final_consumer && (
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            router.post(
                                                customers.toggle.url(
                                                    row.original.id,
                                                ),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {row.original.is_active
                                            ? 'Desactivar'
                                            : 'Activar'}
                                    </DropdownMenuItem>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                ),
        },
    ];

    return (
        <>
            <Head title="Clientes" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Clientes"
                    description="Personas y empresas a las que vendes. Se usan en las ventas y comprobantes."
                    actions={
                        <Can permission="customers.manage">
                            <Button asChild>
                                <Link href={customers.create()}>
                                    <UserPlus /> Nuevo cliente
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
                    searchPlaceholder="Buscar por nombre o número de documento…"
                    emptyTitle="No se encontraron clientes"
                    toolbar={
                        <>
                            <Select
                                value={String(query.type ?? 'todos')}
                                onValueChange={(value) =>
                                    visitList(
                                        query,
                                        {
                                            type:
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
                                    aria-label="Filtrar por tipo de documento"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">
                                        Todos los documentos
                                    </SelectItem>
                                    {documentTypes.map((type) => (
                                        <SelectItem
                                            key={type.value}
                                            value={type.value}
                                        >
                                            {type.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select
                                value={String(query.status ?? 'todos')}
                                onValueChange={(value) =>
                                    visitList(
                                        query,
                                        {
                                            status:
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
                                    className="w-36"
                                    aria-label="Filtrar por estado"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">Todos</SelectItem>
                                    <SelectItem value="activos">
                                        Activos
                                    </SelectItem>
                                    <SelectItem value="inactivos">
                                        Inactivos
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

CustomersIndex.layout = {
    breadcrumbs: [{ title: 'Clientes', href: customers.index() }],
};
