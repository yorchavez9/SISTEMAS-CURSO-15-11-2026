import { Link } from '@inertiajs/react';
import {
    Check,
    Clock,
    Download,
    FileCode2,
    FileText,
    LoaderCircle,
    Plus,
    Printer,
    ReceiptText,
    X,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { useIsMobile } from '@/hooks/use-mobile';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import billing from '@/routes/billing';
import sales from '@/routes/sales';
import type { DocumentStatus, SaleFlash } from '@/types/sales';

const POLL_MS = 3000;
const POLL_MAX = 40; // ~2 minutos; después sigue la consulta programada.

/** Margen alrededor del PDF (px): ninguno, solo se ve el PDF. */
const PAPER_MARGIN = 0;

/** Tamaño de la hoja en pantalla según el formato del PDF. */
const SIZES: Record<string, { width: number; height: string; short: string }> =
    {
        // Ancho del visor: la hoja más el margen gris y la cabecera del visor.
        'ticket-58': { width: 440, height: '88vh', short: '58' },
        'ticket-80': { width: 500, height: '90vh', short: '80' },
        a5: { width: 700, height: '92vh', short: 'A5' },
        a4: { width: 920, height: '94vh', short: 'A4' },
    };

/**
 * Resultado de la venta: solo el PDF del comprobante, flotando sobre el POS
 * (sin fondo ni tarjeta), del tamaño de su formato, con botones flotantes.
 * El estado en SUNAT se actualiza solo mientras no responda.
 */
export function SaleReceiptDialog({
    sale,
    document: initial,
    onNewSale,
}: {
    sale: SaleFlash;
    document: DocumentStatus;
    onNewSale: () => void;
}) {
    const [doc, setDoc] = useState(initial);
    const [format, setFormat] = useState(initial.default_pdf_format);
    const [loading, setLoading] = useState(true);
    const frame = useRef<HTMLIFrameElement>(null);
    const isMobile = useIsMobile();

    useEffect(() => {
        if (doc.final) {
            return;
        }

        let polls = 0;
        const timer = window.setInterval(async () => {
            polls++;

            try {
                const response = await fetch(billing.status.url(doc.id), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (response.ok) {
                    setDoc((await response.json()) as DocumentStatus);
                }
            } catch {
                // Sin conexión momentánea: se reintenta en la siguiente vuelta.
            }

            if (polls >= POLL_MAX) {
                window.clearInterval(timer);
            }
        }, POLL_MS);

        return () => window.clearInterval(timer);
    }, [doc.id, doc.final]);

    const file = (kind: string) =>
        billing.download.url({ document: doc.id, kind });
    // Visor del navegador completo (cabecera, zoom + y −, página), sin el
    // panel lateral de miniaturas.
    const pdfInline = `${file(`pdf_${format}`)}?inline=1#navpanes=0`;
    const size = SIZES[format] ?? SIZES['ticket-80'];

    const print = () => {
        try {
            frame.current?.contentWindow?.focus();
            frame.current?.contentWindow?.print();
        } catch {
            window.open(pdfInline, '_blank', 'noopener');
        }
    };

    const statusText =
        doc.tone === 'success'
            ? 'Aceptado'
            : doc.tone === 'danger'
              ? doc.status_label
              : doc.final
                ? doc.status_label
                : 'SUNAT pendiente';
    const statusDetail = [
        `${doc.type} ${doc.number ?? ''}`.trim(),
        doc.message ?? doc.status_label,
        `Venta ${sale.code} · Total ${formatMoney(sale.total)} · Vuelto ${formatMoney(sale.change)}`,
    ].join('\n');

    return (
        <Dialog open onOpenChange={(open) => !open && onNewSale()}>
            <DialogContent
                showCloseButton={false}
                overlayClassName="bg-transparent"
                className="w-auto max-w-none gap-0 overflow-visible border-0 bg-transparent p-0 shadow-none sm:max-w-none"
                style={{
                    // La hoja más el margen de papel alrededor del PDF.
                    // En celular: casi todo el ancho y espacio abajo para los botones.
                    width: isMobile
                        ? 'calc(100vw - 1.5rem)'
                        : `min(${size.width + PAPER_MARGIN * 2}px, calc(100vw - 6rem))`,
                    height: isMobile ? 'calc(100dvh - 8.5rem)' : size.height,
                    marginTop: isMobile ? '-3rem' : undefined,
                }}
            >
                <DialogTitle className="sr-only">
                    {doc.type} {doc.number}
                </DialogTitle>
                <DialogDescription className="sr-only">
                    {statusDetail}
                </DialogDescription>

                {/* La hoja */}
                {/* El visor de PDF del navegador (cabecera, zoom, hoja centrada),
                    con esquinas redondeadas y sombra sobre el POS. */}
                <div
                    className="relative size-full overflow-hidden rounded-xl bg-neutral-700 shadow-[0_24px_64px_-12px_rgba(0,0,0,0.55),0_8px_24px_-8px_rgba(0,0,0,0.35)] ring-1 ring-black/20"
                    style={{ padding: PAPER_MARGIN }}
                >
                    {doc.files.pdf ? (
                        <>
                            {loading && (
                                <div className="absolute inset-0 flex items-center justify-center">
                                    <span className="flex items-center gap-2 rounded-full bg-background/90 px-3 py-1.5 text-sm shadow">
                                        <LoaderCircle className="size-4 animate-spin" />
                                        Cargando PDF…
                                    </span>
                                </div>
                            )}
                            <iframe
                                key={pdfInline}
                                ref={frame}
                                src={pdfInline}
                                title={`PDF ${doc.number ?? ''}`}
                                className="size-full border-0"
                                onLoad={() => setLoading(false)}
                            />
                        </>
                    ) : (
                        <div className="flex size-full items-center justify-center">
                            <span className="flex max-w-xs items-center gap-2 rounded-2xl bg-background/95 px-4 py-3 text-sm shadow-lg">
                                {doc.final ? (
                                    'La API no registró el comprobante: no hay PDF. Revisa el detalle en Comprobantes.'
                                ) : (
                                    <>
                                        <LoaderCircle className="size-4 shrink-0 animate-spin" />
                                        Registrando el comprobante en la API…
                                    </>
                                )}
                            </span>
                        </div>
                    )}
                </div>

                {/* Botones flotantes, al costado de la hoja */}
                <div className="fixed inset-x-3 bottom-3 flex flex-row flex-wrap items-center justify-center gap-2 sm:absolute sm:inset-x-auto sm:top-0 sm:bottom-auto sm:left-full sm:ml-3 sm:flex-col sm:flex-nowrap sm:items-start sm:justify-start">
                    <span
                        title={statusDetail}
                        className={cn(
                            'flex h-10 items-center gap-1.5 rounded-full px-3 text-sm font-medium whitespace-nowrap shadow-lg',
                            doc.tone === 'success' &&
                                'bg-success text-success-foreground dark:bg-green-700 dark:text-white',
                            doc.tone === 'warning' &&
                                'bg-warning text-warning-foreground',
                            doc.tone === 'danger' &&
                                'bg-destructive text-white',
                        )}
                    >
                        {doc.tone === 'success' ? (
                            <Check className="size-4" />
                        ) : doc.tone === 'danger' ? (
                            <X className="size-4" />
                        ) : doc.final ? (
                            <Clock className="size-4" />
                        ) : (
                            <LoaderCircle className="size-4 animate-spin" />
                        )}
                        {statusText}
                    </span>

                    <div
                        role="radiogroup"
                        aria-label="Tamaño del PDF"
                        className="flex flex-row gap-2 sm:flex-col"
                    >
                        {Object.entries(doc.pdf_formats).map(
                            ([value, label]) => (
                                <Floating
                                    key={value}
                                    label={label}
                                    role="radio"
                                    aria-checked={format === value}
                                    active={format === value}
                                    onClick={() => {
                                        if (value !== format) {
                                            setLoading(true);
                                            setFormat(value);
                                        }
                                    }}
                                >
                                    <span className="text-xs font-semibold">
                                        {SIZES[value]?.short ?? label}
                                    </span>
                                </Floating>
                            ),
                        )}
                    </div>

                    <Floating
                        label="Imprimir"
                        disabled={!doc.files.pdf}
                        onClick={print}
                    >
                        <Printer />
                    </Floating>
                    <Floating
                        label="Descargar PDF"
                        href={doc.files.pdf ? file(`pdf_${format}`) : undefined}
                    >
                        <FileText />
                    </Floating>
                    <Floating
                        label="Descargar XML"
                        href={doc.files.xml ? file('xml') : undefined}
                    >
                        <FileCode2 />
                    </Floating>
                    <Floating
                        label={
                            doc.files.cdr
                                ? 'Descargar CDR'
                                : 'El CDR llega cuando SUNAT responde'
                        }
                        href={doc.files.cdr ? file('cdr') : undefined}
                    >
                        <Download />
                    </Floating>
                    <Floating label="Ver venta" link={sales.show(sale.id).url}>
                        <ReceiptText />
                    </Floating>
                    <Floating
                        label="Nueva venta (Enter)"
                        primary
                        autoFocus
                        onClick={onNewSale}
                    >
                        <Plus />
                    </Floating>
                    <Floating label="Cerrar (Esc)" onClick={onNewSale}>
                        <X />
                    </Floating>
                </div>
            </DialogContent>
        </Dialog>
    );
}

/** Botón redondo flotante (acción, descarga o enlace). */
function Floating({
    label,
    children,
    onClick,
    href,
    link,
    active = false,
    primary = false,
    disabled = false,
    autoFocus = false,
    ...aria
}: {
    label: string;
    children: ReactNode;
    onClick?: () => void;
    href?: string;
    link?: string;
    active?: boolean;
    primary?: boolean;
    disabled?: boolean;
    autoFocus?: boolean;
    role?: string;
    'aria-checked'?: boolean;
}) {
    const classes = cn(
        'flex size-10 items-center justify-center rounded-full shadow-lg ring-1 ring-black/5 transition hover:scale-105 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&_svg]:size-4',
        primary || active
            ? 'bg-primary text-primary-foreground'
            : 'bg-background text-foreground hover:bg-accent',
    );

    if (link !== undefined) {
        return (
            <Link
                href={link}
                title={label}
                aria-label={label}
                className={classes}
            >
                {children}
            </Link>
        );
    }

    if (href !== undefined) {
        return (
            <a
                href={href}
                download
                title={label}
                aria-label={label}
                className={classes}
            >
                {children}
            </a>
        );
    }

    // Descarga aún no disponible: botón deshabilitado con su motivo.
    const unavailable = onClick === undefined;

    return (
        <button
            type="button"
            title={label}
            aria-label={label}
            disabled={disabled || unavailable}
            autoFocus={autoFocus}
            onClick={onClick}
            className={cn(
                classes,
                'disabled:pointer-events-auto disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:scale-100',
            )}
            {...aria}
        >
            {children}
        </button>
    );
}
