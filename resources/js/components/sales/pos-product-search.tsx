import { LoaderCircle, ScanBarcode, Search } from 'lucide-react';
import { forwardRef, useEffect, useState } from 'react';
import { Input } from '@/components/ui/input';
import { Kbd } from '@/components/sales/kbd';
import { getJson } from '@/lib/http';
import { formatMoney } from '@/lib/money';
import { formatQuantity } from '@/lib/quantity';
import { cn } from '@/lib/utils';
import catalog from '@/routes/catalog';
import type { PosProduct } from '@/types';
import { ProductThumb } from '@/components/shared/product-thumb';

/**
 * Búsqueda de productos del POS: código, nombre o código de barras. Enter
 * agrega el primer resultado (lector de barras); flechas para elegir.
 */
export const PosProductSearch = forwardRef<
    HTMLInputElement,
    {
        onPick: (product: PosProduct) => void;
        warehouseId: number | null;
        priceListId: number | null;
    }
>(function PosProductSearch({ onPick, warehouseId, priceListId }, ref) {
    const [term, setTerm] = useState('');
    const [results, setResults] = useState<PosProduct[]>([]);
    const [loading, setLoading] = useState(false);
    const [active, setActive] = useState(0);

    useEffect(() => {
        if (term.trim().length < 1) {
            setResults([]);

            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(() => {
            setLoading(true);
            const query: Record<string, string> = { q: term.trim() };

            if (warehouseId) {
                query.warehouse_id = String(warehouseId);
            }

            if (priceListId) {
                query.price_list_id = String(priceListId);
            }

            getJson<{ results: PosProduct[] }>(
                catalog.products.search.url({ query }),
                controller.signal,
            )
                .then((data) => {
                    setResults(data.results);
                    setActive(0);
                })
                .catch(() => undefined)
                .finally(() => setLoading(false));
        }, 200);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [term, warehouseId, priceListId]);

    const pick = (product: PosProduct) => {
        onPick(product);
        setTerm('');
        setResults([]);
    };

    const showList = term.trim() !== '';

    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                ref={ref}
                value={term}
                onChange={(e) => setTerm(e.target.value)}
                placeholder="Buscar producto por código, nombre o escanear…"
                aria-label="Buscar producto"
                className="h-11 pr-14 pl-9 text-base"
                autoComplete="off"
                onKeyDown={(e) => {
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        setActive((i) => Math.min(i + 1, results.length - 1));
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        setActive((i) => Math.max(i - 1, 0));
                    } else if (e.key === 'Enter' && results[active]) {
                        e.preventDefault();
                        pick(results[active]);
                    } else if (e.key === 'Escape') {
                        setTerm('');
                    }
                }}
            />
            <Kbd className="absolute top-1/2 right-3 -translate-y-1/2">F2</Kbd>
            {showList && (
                <div className="absolute inset-x-0 top-full z-30 mt-1 max-h-80 overflow-y-auto rounded-md border bg-popover p-1 shadow-md">
                    {loading && results.length === 0 && (
                        <div className="flex items-center gap-2 p-3 text-sm text-muted-foreground">
                            <LoaderCircle className="size-4 animate-spin" />
                            Buscando…
                        </div>
                    )}
                    {!loading && results.length === 0 && (
                        <div className="flex items-center justify-center gap-2 p-3 text-sm text-muted-foreground">
                            <ScanBarcode className="size-4" /> Sin resultados.
                        </div>
                    )}
                    {results.map((product, index) => {
                        const out =
                            product.tracks_stock &&
                            product.stock !== null &&
                            Number(product.stock) <= 0;

                        return (
                            <button
                                type="button"
                                key={product.id}
                                onMouseEnter={() => setActive(index)}
                                onClick={() => pick(product)}
                                className={cn(
                                    'flex w-full items-center gap-3 rounded-sm px-3 py-2 text-left text-sm',
                                    index === active && 'bg-accent',
                                )}
                            >
                                <ProductThumb src={product.image} />
                                <div className="min-w-0 flex-1">
                                    <div className="truncate font-medium">
                                        {product.name}
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        <span className="font-mono">
                                            {product.code}
                                        </span>{' '}
                                        · {product.unit}
                                        {product.tracks_stock &&
                                            product.stock !== null && (
                                                <span
                                                    className={cn(
                                                        'ml-1',
                                                        out &&
                                                            'text-destructive',
                                                    )}
                                                >
                                                    · Stock{' '}
                                                    {formatQuantity(
                                                        product.stock,
                                                    )}
                                                </span>
                                            )}
                                        {!product.tracks_stock && ' · Servicio'}
                                    </div>
                                </div>
                                <span className="font-medium tabular-nums">
                                    {formatMoney(product.price)}
                                </span>
                            </button>
                        );
                    })}
                </div>
            )}
        </div>
    );
});
