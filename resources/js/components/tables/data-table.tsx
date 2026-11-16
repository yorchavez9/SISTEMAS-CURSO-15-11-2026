import { router } from '@inertiajs/react';
import {
    flexRender,
    getCoreRowModel,
    useReactTable,
} from '@tanstack/react-table';
import type { ColumnDef } from '@tanstack/react-table';
import { Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { EmptyState } from '@/components/shared/empty-state';
import { DataTablePagination } from '@/components/tables/data-table-pagination';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ListQuery, Paginated } from '@/types/pagination';

/**
 * Navega el listado actual cambiando parámetros de la query string
 * (búsqueda, orden, página o filtros propios de la pantalla).
 */
export function visitList(
    query: ListQuery,
    changes: Partial<ListQuery>,
    only?: string[],
): void {
    const params: ListQuery = { ...query, ...changes };

    Object.keys(params).forEach((key) => {
        if (
            params[key] === '' ||
            params[key] === undefined ||
            params[key] === null
        ) {
            delete params[key];
        }
    });

    router.get(window.location.pathname, params, {
        only,
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

/**
 * Tabla con paginación, orden y búsqueda del lado del servidor.
 * El estado vive en la query string: cada cambio hace una visita Inertia
 * parcial que conserva el scroll y el estado del resto de la página.
 */
export function DataTable<TData>({
    columns,
    paginator,
    query,
    only,
    searchPlaceholder = 'Buscar…',
    toolbar,
    emptyTitle = 'No hay registros',
    emptyDescription,
    searchable = true,
}: {
    columns: ColumnDef<TData>[];
    paginator: Paginated<TData>;
    query: ListQuery;
    only?: string[];
    searchPlaceholder?: string;
    toolbar?: ReactNode;
    emptyTitle?: string;
    emptyDescription?: string;
    /** false oculta la búsqueda (listados sin texto que buscar). */
    searchable?: boolean;
}) {
    const [search, setSearch] = useState(query.search ?? '');
    const firstRender = useRef(true);

    const visit = (changes: Partial<ListQuery>) =>
        visitList(query, changes, only);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        const timeout = window.setTimeout(
            () => visit({ search, page: undefined }),
            300,
        );

        return () => window.clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    // eslint-disable-next-line react-hooks/incompatible-library
    const table = useReactTable({
        data: paginator.data,
        columns,
        getCoreRowModel: getCoreRowModel(),
        manualPagination: true,
        manualSorting: true,
        pageCount: paginator.last_page,
        meta: {
            sort: query.sort,
            direction: query.direction,
            onSort: (column: string) =>
                visit({
                    sort: column,
                    direction:
                        query.sort === column && query.direction === 'asc'
                            ? 'desc'
                            : 'asc',
                    page: undefined,
                }),
        },
    });

    return (
        <div className="space-y-3">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                {searchable && (
                    <div className="relative w-full sm:max-w-xs">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden
                        />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={searchPlaceholder}
                            aria-label={searchPlaceholder}
                            className="pl-8"
                        />
                    </div>
                )}
                {toolbar && (
                    <div className="flex flex-wrap items-center gap-2">
                        {toolbar}
                    </div>
                )}
            </div>

            {paginator.data.length === 0 ? (
                <EmptyState title={emptyTitle} description={emptyDescription} />
            ) : (
                <div className="overflow-hidden rounded-lg border">
                    <Table>
                        <TableHeader>
                            {table.getHeaderGroups().map((headerGroup) => (
                                <TableRow key={headerGroup.id}>
                                    {headerGroup.headers.map((header) => (
                                        <TableHead key={header.id}>
                                            {header.isPlaceholder
                                                ? null
                                                : flexRender(
                                                      header.column.columnDef
                                                          .header,
                                                      header.getContext(),
                                                  )}
                                        </TableHead>
                                    ))}
                                </TableRow>
                            ))}
                        </TableHeader>
                        <TableBody>
                            {table.getRowModel().rows.map((row) => (
                                <TableRow key={row.id}>
                                    {row.getVisibleCells().map((cell) => (
                                        <TableCell key={cell.id}>
                                            {flexRender(
                                                cell.column.columnDef.cell,
                                                cell.getContext(),
                                            )}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}

            <DataTablePagination
                paginator={paginator}
                perPage={query.per_page ?? paginator.per_page}
                onChange={visit}
            />
        </div>
    );
}
