import type { Column, Table } from '@tanstack/react-table';
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type SortMeta = {
    sort?: string;
    direction?: 'asc' | 'desc';
    onSort: (column: string) => void;
};

/**
 * Encabezado ordenable. `sortKey` es el nombre de columna que el backend
 * acepta en su lista blanca de ordenamiento.
 */
export function DataTableColumnHeader<TData, TValue>({
    table,
    title,
    sortKey,
    className,
}: {
    column?: Column<TData, TValue>;
    table: Table<TData>;
    title: string;
    sortKey?: string;
    className?: string;
}) {
    const meta = table.options.meta as SortMeta | undefined;

    if (!sortKey || !meta) {
        return <span className={className}>{title}</span>;
    }

    const active = meta.sort === sortKey;
    const Icon = !active
        ? ChevronsUpDown
        : meta.direction === 'desc'
          ? ArrowDown
          : ArrowUp;

    return (
        <Button
            variant="ghost"
            size="sm"
            className={cn('-ml-3 h-8', className)}
            onClick={() => meta.onSort(sortKey)}
        >
            {title}
            <Icon className="size-3.5" aria-hidden />
        </Button>
    );
}
