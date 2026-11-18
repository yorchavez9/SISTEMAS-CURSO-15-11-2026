import { Package } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

/**
 * Miniatura del producto. La imagen es opcional: sin imagen (o si no
 * carga) se muestra un ícono neutro del mismo tamaño.
 */
export function ProductThumb({
    src,
    className,
}: {
    src?: string | null;
    className?: string;
}) {
    const [failed, setFailed] = useState(false);

    return (
        <div
            className={cn(
                'flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-md bg-muted',
                className,
            )}
        >
            {src && !failed ? (
                <img
                    src={src}
                    alt=""
                    loading="lazy"
                    className="size-full object-cover"
                    onError={() => setFailed(true)}
                />
            ) : (
                <Package
                    className="size-1/2 text-muted-foreground/60"
                    aria-hidden
                />
            )}
        </div>
    );
}
