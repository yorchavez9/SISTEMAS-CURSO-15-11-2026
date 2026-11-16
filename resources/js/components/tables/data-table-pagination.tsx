import {
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ListQuery, Paginated } from '@/types/pagination';

const PAGE_SIZES = [15, 25, 50];

export function DataTablePagination<TData>({
    paginator,
    perPage,
    onChange,
}: {
    paginator: Paginated<TData>;
    perPage: number;
    onChange: (changes: Partial<ListQuery>) => void;
}) {
    const { current_page: page, last_page: lastPage } = paginator;

    return (
        <div className="flex flex-col-reverse items-center justify-between gap-3 text-sm sm:flex-row">
            <p className="text-muted-foreground">
                {paginator.total === 0
                    ? 'Sin resultados'
                    : `Mostrando ${paginator.from}–${paginator.to} de ${paginator.total}`}
            </p>
            <div className="flex items-center gap-4">
                <div className="flex items-center gap-2">
                    <span className="text-muted-foreground">Filas</span>
                    <Select
                        value={String(perPage)}
                        onValueChange={(value) =>
                            onChange({
                                per_page: Number(value),
                                page: undefined,
                            })
                        }
                    >
                        <SelectTrigger
                            className="h-8 w-18"
                            aria-label="Filas por página"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {PAGE_SIZES.map((size) => (
                                <SelectItem key={size} value={String(size)}>
                                    {size}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <span className="text-muted-foreground">
                    Página {page} de {lastPage}
                </span>
                <div className="flex items-center gap-1">
                    <Button
                        variant="outline"
                        size="icon"
                        className="size-8"
                        disabled={page <= 1}
                        onClick={() => onChange({ page: 1 })}
                        aria-label="Primera página"
                    >
                        <ChevronsLeft />
                    </Button>
                    <Button
                        variant="outline"
                        size="icon"
                        className="size-8"
                        disabled={page <= 1}
                        onClick={() => onChange({ page: page - 1 })}
                        aria-label="Página anterior"
                    >
                        <ChevronLeft />
                    </Button>
                    <Button
                        variant="outline"
                        size="icon"
                        className="size-8"
                        disabled={page >= lastPage}
                        onClick={() => onChange({ page: page + 1 })}
                        aria-label="Página siguiente"
                    >
                        <ChevronRight />
                    </Button>
                    <Button
                        variant="outline"
                        size="icon"
                        className="size-8"
                        disabled={page >= lastPage}
                        onClick={() => onChange({ page: lastPage })}
                        aria-label="Última página"
                    >
                        <ChevronsRight />
                    </Button>
                </div>
            </div>
        </div>
    );
}
