import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ImageOff, MoreHorizontal, Plus } from 'lucide-react';
import { Can } from '@/components/shared/can';
import { Money } from '@/components/shared/money';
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
import { useCan } from '@/hooks/use-can';
import products from '@/routes/products';
import type { ListQuery, Option, Paginated, ProductRow } from '@/types';

type Props = {
    products: Paginated<ProductRow>;
    query: ListQuery;
    categories: Option[];
};

const ONLY = ['products', 'query'];

const affectationLabel: Record<string, string> = {
    '10': 'Gravado',
    '17': 'IVAP',
    '20': 'Exonerado',
    '30': 'Inafecto',
    '40': 'Exportación',
};

export default function ProductsIndex({
    products: paginator,
    query,
    categories,
}: Props) {
    const { can } = useCan();

    const columns: ColumnDef<ProductRow>[] = [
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
                <div className="flex items-center gap-3">
                    <div className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted">
                        {row.original.image ? (
                            <img
                                src={row.original.image}
                                alt=""
                                className="size-full object-cover"
                                loading="lazy"
                            />
                        ) : (
                            <ImageOff
                                className="size-4 text-muted-foreground"
                                aria-hidden
                            />
                        )}
                    </div>
                    <div className="min-w-0">
                        <div className="truncate font-medium">
                            {row.original.name}
                        </div>
                        <div className="text-xs text-muted-foreground">
                            <span className="font-mono">
                                {row.original.code}
                            </span>
                            {row.original.category &&
                                ` · ${row.original.category}`}
                        </div>
                    </div>
                </div>
            ),
        },
        {
            id: 'type',
            meta: { hideBelow: 'lg', label: 'Tipo' },
            header: 'Tipo',
            cell: ({ row }) => (
                <div className="flex flex-wrap gap-1">
                    <Badge variant="secondary">
                        {row.original.type === 'servicio' ? 'Servicio' : 'Bien'}
                    </Badge>
                    <Badge variant="outline">
                        {affectationLabel[row.original.igv_affectation] ??
                            row.original.igv_affectation}
                    </Badge>
                </div>
            ),
        },
        {
            accessorKey: 'unit',
            meta: { hideBelow: 'md', label: 'Unidad' },
            header: 'Unidad',
            cell: ({ row }) => (
                <span className="font-mono text-xs">{row.original.unit}</span>
            ),
        },
        {
            accessorKey: 'sale_price',
            meta: { hideBelow: null, label: 'Precio' },
            header: ({ table }) => (
                <div className="text-right">
                    <DataTableColumnHeader
                        table={table}
                        title="Precio"
                        sortKey="sale_price"
                    />
                </div>
            ),
            cell: ({ row }) => (
                <Money amount={row.original.sale_price} className="block" />
            ),
        },
        {
            id: 'status',
            meta: { hideBelow: 'sm', label: 'Estado' },
            header: 'Estado',
            cell: ({ row }) => (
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
                can('products.manage') && (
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
                                    <Link href={products.edit(row.original.id)}>
                                        Editar
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    onSelect={() =>
                                        router.post(
                                            products.toggle.url(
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
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                ),
        },
    ];

    return (
        <>
            <Head title="Productos" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Productos"
                    description="Productos y servicios que vendes. Los precios incluyen IGV."
                    actions={
                        <Can permission="products.manage">
                            <Button asChild>
                                <Link href={products.create()}>
                                    <Plus />
                                    Nuevo producto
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
                    searchPlaceholder="Buscar por código, nombre o código de barras…"
                    emptyTitle="No se encontraron productos"
                    emptyDescription="Crea tu primer producto o ajusta los filtros."
                    toolbar={
                        <>
                            <Select
                                value={String(query.category ?? 'todas')}
                                onValueChange={(value) =>
                                    visitList(
                                        query,
                                        {
                                            category:
                                                value === 'todas'
                                                    ? undefined
                                                    : value,
                                            page: undefined,
                                        },
                                        ONLY,
                                    )
                                }
                            >
                                <SelectTrigger
                                    className="w-48"
                                    aria-label="Filtrar por categoría"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todas">
                                        Todas las categorías
                                    </SelectItem>
                                    {categories.map((category) => (
                                        <SelectItem
                                            key={category.id}
                                            value={String(category.id)}
                                        >
                                            {category.label}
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

ProductsIndex.layout = {
    breadcrumbs: [{ title: 'Productos', href: products.index() }],
};
