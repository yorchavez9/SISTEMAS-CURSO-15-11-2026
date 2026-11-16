import { LoaderCircle, Plus, ScanBarcode } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { getJson } from '@/lib/http';
import catalog from '@/routes/catalog';

export type PickedProduct = {
    id: number;
    code: string;
    name: string;
    unit: string;
    sale_price: string;
    stock: string | null;
};

/**
 * Buscador de productos que controlan stock (código, nombre o código de
 * barras). Con `warehouseId` muestra el stock disponible en ese almacén.
 */
export function ProductPicker({
    onPick,
    warehouseId,
    label = 'Agregar producto',
    exclude = [],
}: {
    onPick: (product: PickedProduct) => void;
    warehouseId?: number | null;
    label?: string;
    exclude?: number[];
}) {
    const [open, setOpen] = useState(false);
    const [term, setTerm] = useState('');
    const [results, setResults] = useState<PickedProduct[]>([]);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (term.trim().length < 1) {
            setResults([]);

            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(() => {
            setLoading(true);
            const query: Record<string, string> = {
                q: term.trim(),
                stock_only: '1',
            };

            if (warehouseId) {
                query.warehouse_id = String(warehouseId);
            }

            getJson<{ results: PickedProduct[] }>(
                catalog.products.search.url({ query }),
                controller.signal,
            )
                .then((data) => setResults(data.results))
                .catch(() => undefined)
                .finally(() => setLoading(false));
        }, 250);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [term, warehouseId]);

    const pick = (product: PickedProduct) => {
        onPick(product);
        setTerm('');
        setResults([]);
        setOpen(false);
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button type="button" variant="outline">
                    <Plus /> {label}
                </Button>
            </PopoverTrigger>
            <PopoverContent className="w-96 p-0" align="start">
                <Command shouldFilter={false}>
                    <CommandInput
                        placeholder="Código, nombre o código de barras…"
                        value={term}
                        onValueChange={setTerm}
                        onKeyDown={(e) => {
                            // Lector de código de barras: Enter con coincidencia exacta.
                            if (e.key === 'Enter' && results.length === 1) {
                                e.preventDefault();
                                pick(results[0]);
                            }
                        }}
                    />
                    <CommandList>
                        {loading && (
                            <div className="flex items-center gap-2 p-3 text-sm text-muted-foreground">
                                <LoaderCircle className="size-4 animate-spin" />{' '}
                                Buscando…
                            </div>
                        )}
                        {!loading && (
                            <CommandEmpty>
                                <span className="flex items-center justify-center gap-2">
                                    <ScanBarcode className="size-4" />
                                    {term
                                        ? 'Sin resultados.'
                                        : 'Escribe o escanea.'}
                                </span>
                            </CommandEmpty>
                        )}
                        <CommandGroup>
                            {results.map((product) => (
                                <CommandItem
                                    key={product.id}
                                    value={String(product.id)}
                                    disabled={exclude.includes(product.id)}
                                    onSelect={() => pick(product)}
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="truncate">
                                            {product.name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            <span className="font-mono">
                                                {product.code}
                                            </span>{' '}
                                            · {product.unit}
                                        </div>
                                    </div>
                                    {product.stock !== null && (
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            Stock {Number(product.stock)}
                                        </span>
                                    )}
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
