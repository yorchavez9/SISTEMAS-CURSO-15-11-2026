import { router } from '@inertiajs/react';
import {
    flexRender,
    getCoreRowModel,
    useReactTable,
} from '@tanstack/react-table';
import type { ColumnDef } from '@tanstack/react-table';
import type { Column } from '@tanstack/react-table';
import { Minus, Plus, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Fragment, useEffect, useRef, useState } from 'react';
import { EmptyState } from '@/components/shared/empty-state';
import { DataTablePagination } from '@/components/tables/data-table-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import type { ListQuery, Paginated } from '@/types/pagination';

type Breakpoint = 'sm' | 'md' | 'lg' | 'xl';

const ORDER: Breakpoint[] = ['sm', 'md', 'lg', 'xl'];
/** Celda visible solo desde el punto de quiebre (literal, para Tailwind). */
const SHOW_FROM: Record<Breakpoint, string> = {
    sm: 'hidden sm:table-cell',
    md: 'hidden md:table-cell',
    lg: 'hidden lg:table-cell',
    xl: 'hidden xl:table-cell',
};
/** Visible solo por debajo del punto de quiebre (el «+» y su detalle). */
const HIDE_FROM: Record<Breakpoint, string> = {
    sm: 'sm:hidden',
    md: 'md:hidden',
    lg: 'lg:hidden',
    xl: 'xl:hidden',
};

/**
 * Prioridad de una columna: la definida en `meta.hideBelow`; si no, por
 * posición (las dos primeras y «acciones» siempre visibles).
 */
function hideBelowOf<TData>(
    column: Column<TData, unknown>,
    index: number,
): Breakpoint | null {
    const meta = column.columnDef.meta;

    if (meta && 'hideBelow' in meta) {
        return meta.hideBelow ?? null;
    }

    if (column.id === 'actions' || index < 2) {
        return null;
    }

    return index === 2 ? 'sm' : index === 3 ? 'md' : 'lg';
}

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

    // Columnas que se ocultan en pantallas angostas y pasan a la fila «+».
    const columnsList = table.getAllLeafColumns();
    const hideBelow = new Map(
        columnsList.map((column, index) => [
            column.id,
            hideBelowOf(column, index),
        ]),
    );
    const hiddenSome = [...hideBelow.values()].filter(
        (bp): bp is Breakpoint => bp !== null,
    );
    const widest =
        hiddenSome.length > 0
            ? ORDER[Math.max(...hiddenSome.map((bp) => ORDER.indexOf(bp)))]
            : null;
    const [expanded, setExpanded] = useState<Record<string, boolean>>({});
    const cellClass = (columnId: string) => {
        const bp = hideBelow.get(columnId);

        return bp ? SHOW_FROM[bp] : undefined;
    };
    const labelOf = (column: Column<TData, unknown>) =>
        column.columnDef.meta?.label ??
        (typeof column.columnDef.header === 'string'
            ? column.columnDef.header
            : null);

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
                <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                    <Table>
                        <TableHeader>
                            {table.getHeaderGroups().map((headerGroup) => (
                                <TableRow key={headerGroup.id}>
                                    {widest && (
                                        <TableHead
                                            className={cn(
                                                'w-10 px-2',
                                                HIDE_FROM[widest],
                                            )}
                                        >
                                            <span className="sr-only">
                                                Más datos
                                            </span>
                                        </TableHead>
                                    )}
                                    {headerGroup.headers.map((header) => (
                                        <TableHead
                                            key={header.id}
                                            className={cellClass(
                                                header.column.id,
                                            )}
                                        >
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
                            {table.getRowModel().rows.map((row) => {
                                const open = expanded[row.id] === true;
                                const hiddenCells = row
                                    .getVisibleCells()
                                    .filter(
                                        (cell) =>
                                            hideBelow.get(cell.column.id) !=
                                            null,
                                    );

                                return (
                                    <Fragment key={row.id}>
                                        <TableRow
                                            data-state={
                                                open ? 'selected' : undefined
                                            }
                                        >
                                            {widest && (
                                                <TableCell
                                                    className={cn(
                                                        'w-10 px-2',
                                                        HIDE_FROM[widest],
                                                    )}
                                                >
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="size-6 rounded-full text-primary hover:bg-primary/10 hover:text-primary"
                                                        aria-expanded={open}
                                                        aria-label={
                                                            open
                                                                ? 'Ocultar datos'
                                                                : 'Ver más datos'
                                                        }
                                                        onClick={() =>
                                                            setExpanded(
                                                                (current) => ({
                                                                    ...current,
                                                                    [row.id]:
                                                                        !open,
                                                                }),
                                                            )
                                                        }
                                                    >
                                                        {open ? (
                                                            <Minus />
                                                        ) : (
                                                            <Plus />
                                                        )}
                                                    </Button>
                                                </TableCell>
                                            )}
                                            {row
                                                .getVisibleCells()
                                                .map((cell) => (
                                                    <TableCell
                                                        key={cell.id}
                                                        className={cellClass(
                                                            cell.column.id,
                                                        )}
                                                    >
                                                        {flexRender(
                                                            cell.column
                                                                .columnDef.cell,
                                                            cell.getContext(),
                                                        )}
                                                    </TableCell>
                                                ))}
                                        </TableRow>
                                        {widest && open && (
                                            <TableRow
                                                className={cn(
                                                    'bg-muted/30 hover:bg-muted/30',
                                                    HIDE_FROM[widest],
                                                )}
                                            >
                                                <TableCell
                                                    colSpan={
                                                        row.getVisibleCells()
                                                            .length + 1
                                                    }
                                                    className="py-3"
                                                >
                                                    <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                                                        {hiddenCells.map(
                                                            (cell) => {
                                                                const bp =
                                                                    hideBelow.get(
                                                                        cell
                                                                            .column
                                                                            .id,
                                                                    );
                                                                const label =
                                                                    labelOf(
                                                                        cell.column,
                                                                    );
                                                                const header =
                                                                    table
                                                                        .getFlatHeaders()
                                                                        .find(
                                                                            (
                                                                                h,
                                                                            ) =>
                                                                                h
                                                                                    .column
                                                                                    .id ===
                                                                                cell
                                                                                    .column
                                                                                    .id,
                                                                        );

                                                                return (
                                                                    <div
                                                                        key={
                                                                            cell.id
                                                                        }
                                                                        className={cn(
                                                                            'min-w-0 space-y-1',
                                                                            bp &&
                                                                                HIDE_FROM[
                                                                                    bp
                                                                                ],
                                                                        )}
                                                                    >
                                                                        <dt className="pointer-events-none text-xs font-medium text-muted-foreground">
                                                                            {label ??
                                                                                (header
                                                                                    ? flexRender(
                                                                                          header
                                                                                              .column
                                                                                              .columnDef
                                                                                              .header,
                                                                                          header.getContext(),
                                                                                      )
                                                                                    : cell
                                                                                          .column
                                                                                          .id)}
                                                                        </dt>
                                                                        <dd className="min-w-0 text-sm">
                                                                            {flexRender(
                                                                                cell
                                                                                    .column
                                                                                    .columnDef
                                                                                    .cell,
                                                                                cell.getContext(),
                                                                            )}
                                                                        </dd>
                                                                    </div>
                                                                );
                                                            },
                                                        )}
                                                    </dl>
                                                </TableCell>
                                            </TableRow>
                                        )}
                                    </Fragment>
                                );
                            })}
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
