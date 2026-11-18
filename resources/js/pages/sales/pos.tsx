import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Minus,
    Plus,
    ShoppingCart,
    Trash2,
    Wallet,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { CustomerPicker } from '@/components/sales/customer-picker';
import { SaleReceiptDialog } from '@/components/sales/sale-receipt-dialog';
import { Kbd } from '@/components/sales/kbd';
import { PaymentDialog } from '@/components/sales/payment-dialog';
import type { PaymentSubmit } from '@/components/sales/payment-dialog';
import { PosProductSearch } from '@/components/sales/pos-product-search';
import { EmptyState } from '@/components/shared/empty-state';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { formatMoney } from '@/lib/money';
import { formatQuantity } from '@/lib/quantity';
import { calculateSale, toScaled } from '@/lib/sale-calculator';
import cash from '@/routes/cash';
import sales from '@/routes/sales';
import type {
    DocumentKind,
    PosCustomer,
    PosPaymentMethod,
    PosProduct,
    PosSettings,
    SaleFlash,
} from '@/types';
import { ProductThumb } from '@/components/shared/product-thumb';

type CartLine = {
    key: number;
    product: PosProduct;
    quantity: string;
    unitPrice: string;
    discount: string;
};

type Props = {
    settings: PosSettings;
    documentKinds: { value: DocumentKind; label: string }[];
    paymentMethods: PosPaymentMethod[];
    priceLists: { id: number; name: string }[];
    finalConsumer: PosCustomer;
    session: { id: number; code: string; register: string | null } | null;
    establishment: { id: number; name: string } | null;
    warehouse: { id: number; name: string } | null;
    can: {
        override_price: boolean;
        open_cash: boolean;
        manage_customers: boolean;
    };
};

const BASE_PRICE = 'base';
let lineKey = 1;

const newKey = (): string =>
    typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
              const r = (Math.random() * 16) | 0;

              return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
          });

const stepQuantity = (value: string, delta: number): string => {
    const next = Math.max(0, Number(value || 0) + delta);

    return String(Math.round(next * 10000) / 10000);
};

export default function Pos({
    settings,
    documentKinds,
    paymentMethods,
    priceLists,
    finalConsumer,
    session,
    establishment,
    warehouse,
    can,
}: Props) {
    // Comprobante predeterminado de la empresa (si sigue habilitado).
    const defaultKind: DocumentKind = documentKinds.some(
        (k) => k.value === settings.default_document_kind,
    )
        ? settings.default_document_kind
        : (documentKinds[0]?.value ?? 'nota_venta');
    const [kind, setKind] = useState<DocumentKind>(defaultKind);
    const [customer, setCustomer] = useState<PosCustomer>(finalConsumer);
    const [priceListId, setPriceListId] = useState<number | null>(null);
    const [lines, setLines] = useState<CartLine[]>([]);
    const [globalDiscount, setGlobalDiscount] = useState('');
    const [notes, setNotes] = useState('');
    const [paying, setPaying] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [lastSale, setLastSale] = useState<SaleFlash | null>(null);
    const [idempotencyKey, setIdempotencyKey] = useState(newKey);
    const searchRef = useRef<HTMLInputElement>(null);

    const calc = useMemo(
        () =>
            calculateSale(
                settings.igv_rate,
                settings.icbper_amount,
                lines.map((l) => ({
                    quantity: l.quantity,
                    unitPrice: l.unitPrice,
                    discount: l.discount,
                    affectation: l.product.igv_affectation,
                    icbper: l.product.icbper,
                })),
                globalDiscount || '0',
                settings.ivap_rate,
            ),
        [
            lines,
            globalDiscount,
            settings.igv_rate,
            settings.icbper_amount,
            settings.ivap_rate,
        ],
    );

    // Reglas visibles antes de cobrar (el backend las vuelve a validar).
    const blocker = useMemo((): string | null => {
        if (lines.length === 0) {
            return 'Agrega productos a la venta.';
        }

        if (calc.error) {
            return calc.error;
        }

        if (kind === 'factura' && customer.document_type !== '6') {
            return 'La factura requiere un cliente con RUC.';
        }

        if (
            kind === 'boleta' &&
            customer.is_final_consumer &&
            toScaled(calc.total, 2) >= toScaled(settings.boleta_threshold, 2)
        ) {
            return `Las boletas desde ${formatMoney(settings.boleta_threshold)} deben identificar al cliente.`;
        }

        if (!can.override_price) {
            const below = lines.find((l, i) => {
                if (!l.product.min_price) {
                    return false;
                }

                const line = calc.lines[i];
                const effective =
                    (Number(line.gross) - Number(line.discount)) /
                    Number(l.quantity || 1);

                return effective + 0.000001 < Number(l.product.min_price);
            });

            if (below) {
                return `«${below.product.name}» quedaría bajo su precio mínimo (${formatMoney(below.product.min_price)}).`;
            }
        }

        return null;
    }, [
        lines,
        calc,
        kind,
        customer,
        settings.boleta_threshold,
        can.override_price,
    ]);

    const addProduct = useCallback((product: PosProduct) => {
        setLines((current) => {
            const existing = current.find((l) => l.product.id === product.id);

            if (existing) {
                return current.map((l) =>
                    l.key === existing.key
                        ? { ...l, quantity: stepQuantity(l.quantity, 1) }
                        : l,
                );
            }

            return [
                ...current,
                {
                    key: lineKey++,
                    product,
                    quantity: '1',
                    unitPrice: String(Number(product.price)),
                    discount: '',
                },
            ];
        });
        searchRef.current?.focus();
    }, []);

    const updateLine = (key: number, changes: Partial<CartLine>) =>
        setLines((current) =>
            current.map((l) => (l.key === key ? { ...l, ...changes } : l)),
        );

    const resetSale = useCallback(() => {
        setLines([]);
        setGlobalDiscount('');
        setNotes('');
        setCustomer(finalConsumer);
        setPriceListId(null);
        setKind(defaultKind);
        setErrors({});
        setIdempotencyKey(newKey());
        searchRef.current?.focus();
    }, [finalConsumer, defaultKind]);

    // Atajos: F2 buscar, F9 cobrar.
    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'F2') {
                event.preventDefault();
                searchRef.current?.focus();
            }

            if (event.key === 'F9') {
                event.preventDefault();

                if (!blocker && !paying && !lastSale) {
                    setErrors({});
                    setPaying(true);
                }
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [blocker, paying, lastSale]);

    // Resultado de la venta (flash del backend).
    useEffect(
        () =>
            router.on('flash', (event) => {
                const sale = (event as CustomEvent).detail?.flash?.sale as
                    | SaleFlash
                    | undefined;

                if (sale) {
                    setLastSale(sale);
                }
            }),
        [],
    );

    const changeCustomer = (next: PosCustomer) => {
        setCustomer(next);

        if (
            next.document_type === '6' &&
            kind === 'boleta' &&
            documentKinds.some((k) => k.value === 'factura')
        ) {
            setKind('factura');
        }

        if (next.price_list_id !== priceListId) {
            setPriceListId(next.price_list_id);
        }
    };

    const submit = (payment: PaymentSubmit) => {
        setProcessing(true);
        router.post(
            sales.store.url(),
            {
                idempotency_key: idempotencyKey,
                document_kind: kind,
                customer_id: customer.id,
                price_list_id: priceListId,
                global_discount: globalDiscount || '0',
                notes: notes || null,
                items: lines.map((l) => ({
                    product_id: l.product.id,
                    quantity: l.quantity,
                    unit_price: can.override_price ? l.unitPrice : null,
                    discount: l.discount || null,
                })),
                ...payment,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (e) => setErrors(e as Record<string, string>),
                onSuccess: () => {
                    setPaying(false);
                    resetSale();
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <>
            <Head title="Punto de venta" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                {!session && settings.require_cash_session && (
                    <Alert>
                        <Wallet />
                        <AlertTitle>
                            No tienes un turno de caja abierto
                        </AlertTitle>
                        <AlertDescription className="flex flex-wrap items-center gap-2">
                            Puedes registrar ventas al crédito; para cobrar,
                            abre tu caja.
                            {can.open_cash && (
                                <Button asChild size="sm" variant="outline">
                                    <Link href={cash.index()}>Abrir caja</Link>
                                </Button>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid flex-1 gap-4 lg:grid-cols-[1fr_24rem]">
                    <div className="flex min-w-0 flex-col gap-4">
                        <PosProductSearch
                            ref={searchRef}
                            onPick={addProduct}
                            warehouseId={warehouse?.id ?? null}
                            priceListId={priceListId}
                        />

                        <Card className="@container flex-1 gap-0 py-0">
                            {lines.length === 0 ? (
                                <EmptyState
                                    icon={ShoppingCart}
                                    title="Carrito vacío"
                                    description="Busca un producto o escanea su código de barras."
                                />
                            ) : (
                                <div className="divide-y divide-border/60">
                                    {lines.map((line, index) => {
                                        const calcLine = calc.lines[index];
                                        const overStock =
                                            line.product.tracks_stock &&
                                            line.product.stock !== null &&
                                            Number(line.quantity) >
                                                Number(line.product.stock);

                                        return (
                                            <div
                                                key={line.key}
                                                className="grid grid-cols-2 items-end gap-x-3 gap-y-2 p-3 @md:grid-cols-4 @3xl:grid-cols-[minmax(8rem,1fr)_auto_7rem_7rem_6.5rem_auto] @3xl:items-center"
                                            >
                                                <div className="flex min-w-0 items-center gap-3 self-center @md:col-span-3 @3xl:col-span-1">
                                                    <ProductThumb
                                                        src={line.product.image}
                                                    />
                                                    <div className="min-w-0 flex-1">
                                                        <div className="truncate font-medium">
                                                            {line.product.name}
                                                        </div>
                                                        <div className="text-xs text-muted-foreground">
                                                            <span className="font-mono">
                                                                {
                                                                    line.product
                                                                        .code
                                                                }
                                                            </span>{' '}
                                                            ·{' '}
                                                            {line.product.unit}
                                                            {line.product
                                                                .igv_affectation !==
                                                                '10' &&
                                                                ` · Afect. ${line.product.igv_affectation}`}
                                                            {line.product
                                                                .icbper &&
                                                                ' · ICBPER'}
                                                        </div>
                                                        {overStock && (
                                                            <div className="mt-1 flex items-center gap-1 text-xs text-destructive">
                                                                <AlertTriangle className="size-3" />
                                                                Stock
                                                                disponible:{' '}
                                                                {formatQuantity(
                                                                    line.product
                                                                        .stock,
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                                <div className="grid gap-0.5">
                                                    <span className="text-[11px] text-muted-foreground @3xl:hidden">
                                                        Cantidad
                                                    </span>
                                                    <div className="flex items-center gap-1">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="icon"
                                                            className="size-8 shrink-0"
                                                            aria-label="Restar uno"
                                                            onClick={() =>
                                                                updateLine(
                                                                    line.key,
                                                                    {
                                                                        quantity:
                                                                            stepQuantity(
                                                                                line.quantity,
                                                                                -1,
                                                                            ),
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            <Minus />
                                                        </Button>
                                                        <Input
                                                            aria-label={`Cantidad de ${line.product.name}`}
                                                            inputMode="decimal"
                                                            value={
                                                                line.quantity
                                                            }
                                                            onChange={(e) =>
                                                                updateLine(
                                                                    line.key,
                                                                    {
                                                                        quantity:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                            className="h-8 w-14 min-w-0 px-1 text-center tabular-nums"
                                                        />
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="icon"
                                                            className="size-8 shrink-0"
                                                            aria-label="Sumar uno"
                                                            onClick={() =>
                                                                updateLine(
                                                                    line.key,
                                                                    {
                                                                        quantity:
                                                                            stepQuantity(
                                                                                line.quantity,
                                                                                1,
                                                                            ),
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            <Plus />
                                                        </Button>
                                                    </div>
                                                </div>
                                                <div className="grid gap-0.5">
                                                    <span className="text-[11px] text-muted-foreground @3xl:hidden">
                                                        Precio
                                                    </span>
                                                    {can.override_price ? (
                                                        <Input
                                                            aria-label={`Precio de ${line.product.name}`}
                                                            inputMode="decimal"
                                                            value={
                                                                line.unitPrice
                                                            }
                                                            onChange={(e) =>
                                                                updateLine(
                                                                    line.key,
                                                                    {
                                                                        unitPrice:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                            className="h-8 text-right tabular-nums"
                                                        />
                                                    ) : (
                                                        <span className="text-right text-sm tabular-nums">
                                                            {formatMoney(
                                                                line.unitPrice,
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="grid gap-0.5">
                                                    <span className="text-[11px] text-muted-foreground @3xl:hidden">
                                                        Descuento
                                                    </span>
                                                    <Input
                                                        aria-label={`Descuento de ${line.product.name}`}
                                                        inputMode="decimal"
                                                        placeholder="Desc."
                                                        value={line.discount}
                                                        onChange={(e) =>
                                                            updateLine(
                                                                line.key,
                                                                {
                                                                    discount:
                                                                        e.target
                                                                            .value,
                                                                },
                                                            )
                                                        }
                                                        className="h-8 text-right tabular-nums"
                                                    />
                                                </div>
                                                <div className="grid gap-0.5 text-right">
                                                    <span className="text-[11px] text-muted-foreground @3xl:hidden">
                                                        Total
                                                    </span>
                                                    <span className="flex h-8 items-center justify-end font-medium tabular-nums">
                                                        {formatMoney(
                                                            calcLine?.total,
                                                        )}
                                                    </span>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="col-start-2 row-start-1 self-start justify-self-end @md:col-start-4 @3xl:col-start-auto @3xl:row-start-auto @3xl:self-center"
                                                    aria-label={`Quitar ${line.product.name}`}
                                                    onClick={() =>
                                                        setLines((current) =>
                                                            current.filter(
                                                                (l) =>
                                                                    l.key !==
                                                                    line.key,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </Card>
                    </div>

                    <div className="flex flex-col gap-4">
                        <Card className="gap-4">
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Comprobante
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <ToggleGroup
                                    type="single"
                                    variant="outline"
                                    value={kind}
                                    onValueChange={(v) =>
                                        v && setKind(v as DocumentKind)
                                    }
                                    className="w-full"
                                >
                                    {documentKinds.map((k) => (
                                        <ToggleGroupItem
                                            key={k.value}
                                            value={k.value}
                                            className="flex-1"
                                        >
                                            {k.label}
                                        </ToggleGroupItem>
                                    ))}
                                </ToggleGroup>
                                <div className="grid gap-2">
                                    <Label>Cliente</Label>
                                    <CustomerPicker
                                        value={customer}
                                        onChange={changeCustomer}
                                        finalConsumer={finalConsumer}
                                        canCreate={can.manage_customers}
                                        preferRuc={kind === 'factura'}
                                    />
                                </div>
                                {priceLists.length > 0 && (
                                    <div className="grid gap-2">
                                        <Label htmlFor="pos-price-list">
                                            Lista de precios
                                        </Label>
                                        <Select
                                            value={
                                                priceListId
                                                    ? String(priceListId)
                                                    : BASE_PRICE
                                            }
                                            onValueChange={(v) =>
                                                setPriceListId(
                                                    v === BASE_PRICE
                                                        ? null
                                                        : Number(v),
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="pos-price-list"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={BASE_PRICE}>
                                                    Precio de venta
                                                </SelectItem>
                                                {priceLists.map((l) => (
                                                    <SelectItem
                                                        key={l.id}
                                                        value={String(l.id)}
                                                    >
                                                        {l.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {lines.length > 0 && (
                                            <p className="text-xs text-muted-foreground">
                                                Los productos ya agregados
                                                conservan su precio.
                                            </p>
                                        )}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="gap-4">
                            <CardContent className="space-y-3 text-sm">
                                <div className="flex items-center justify-between gap-3">
                                    <Label htmlFor="pos-global-discount">
                                        Descuento global
                                    </Label>
                                    <Input
                                        id="pos-global-discount"
                                        inputMode="decimal"
                                        placeholder="0.00"
                                        value={globalDiscount}
                                        onChange={(e) =>
                                            setGlobalDiscount(e.target.value)
                                        }
                                        className="h-8 w-28 text-right tabular-nums"
                                    />
                                </div>
                                <Separator />
                                <TotalRow
                                    label="Op. gravadas"
                                    value={calc.opGravadas}
                                />
                                {calc.opExoneradas !== '0.00' && (
                                    <TotalRow
                                        label="Op. exoneradas"
                                        value={calc.opExoneradas}
                                    />
                                )}
                                {calc.opInafectas !== '0.00' && (
                                    <TotalRow
                                        label="Op. inafectas"
                                        value={calc.opInafectas}
                                    />
                                )}
                                {calc.opExportacion !== '0.00' && (
                                    <TotalRow
                                        label="Exportación"
                                        value={calc.opExportacion}
                                    />
                                )}
                                <TotalRow
                                    label={`IGV (${Number(settings.igv_rate)} %)`}
                                    value={calc.igv}
                                />
                                {calc.icbper !== '0.00' && (
                                    <TotalRow
                                        label="ICBPER"
                                        value={calc.icbper}
                                    />
                                )}
                                {calc.totalDiscount !== '0.00' && (
                                    <TotalRow
                                        label="Descuentos"
                                        value={calc.totalDiscount}
                                        muted
                                    />
                                )}
                                <Separator />
                                <div className="flex items-baseline justify-between">
                                    <span className="font-medium">Total</span>
                                    <span className="text-3xl font-semibold tracking-tight tabular-nums">
                                        {formatMoney(calc.total)}
                                    </span>
                                </div>
                                <Input
                                    aria-label="Observaciones"
                                    placeholder="Observaciones (opcional)"
                                    value={notes}
                                    maxLength={500}
                                    onChange={(e) => setNotes(e.target.value)}
                                />
                                {blocker && lines.length > 0 && (
                                    <p className="flex items-start gap-2 text-sm text-warning-foreground dark:text-warning">
                                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                        {blocker}
                                    </p>
                                )}
                                <Button
                                    size="lg"
                                    className="h-12 w-full text-base"
                                    disabled={blocker !== null}
                                    onClick={() => {
                                        setErrors({});
                                        setPaying(true);
                                    }}
                                >
                                    Cobrar{' '}
                                    <Kbd className="ml-2 border-primary-foreground/30 bg-transparent text-primary-foreground/80">
                                        F9
                                    </Kbd>
                                </Button>
                                {lines.length > 0 && (
                                    <Button
                                        variant="ghost"
                                        className="w-full"
                                        onClick={resetSale}
                                    >
                                        Cancelar venta
                                    </Button>
                                )}
                            </CardContent>
                        </Card>

                        <p className="text-center text-xs text-muted-foreground">
                            {establishment?.name ?? 'Sin sucursal'}
                            {warehouse && ` · ${warehouse.name}`}
                            {session &&
                                ` · Turno ${session.code}${session.register ? ` (${session.register})` : ''}`}
                        </p>
                    </div>
                </div>
            </div>

            {paying && (
                <PaymentDialog
                    total={calc.total}
                    methods={paymentMethods}
                    canCollect={
                        session !== null || !settings.require_cash_session
                    }
                    allowCredit={settings.allow_credit}
                    maxInstallments={settings.max_installments}
                    intervalDays={settings.installment_interval_days}
                    quickAmounts={settings.quick_cash_amounts}
                    canCredit={!customer.is_final_consumer}
                    processing={processing}
                    errors={errors}
                    onSubmit={submit}
                    onClose={() => setPaying(false)}
                    documentKind={kind}
                    sendModeChoice={settings.send_mode_choice}
                    defaultSendMode={
                        kind === 'factura' || kind === 'boleta'
                            ? settings.default_send_mode[kind]
                            : null
                    }
                />
            )}

            {lastSale?.document && (
                <SaleReceiptDialog
                    sale={lastSale}
                    document={lastSale.document}
                    onNewSale={() => {
                        setLastSale(null);
                        searchRef.current?.focus();
                    }}
                />
            )}

            {lastSale && !lastSale.document && (
                <Dialog
                    open
                    onOpenChange={(open) => !open && setLastSale(null)}
                >
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader className="items-center text-center">
                            <CheckCircle2 className="size-12 text-success" />
                            <DialogTitle>
                                Venta {lastSale.code} registrada
                            </DialogTitle>
                            <DialogDescription>
                                {lastSale.document_kind}: venta registrada sin
                                comprobante electrónico.
                            </DialogDescription>
                        </DialogHeader>
                        <dl className="grid grid-cols-2 gap-3 rounded-md bg-muted/50 p-4 text-center">
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Total
                                </dt>
                                <dd className="text-xl font-semibold tabular-nums">
                                    {formatMoney(lastSale.total)}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {toScaled(lastSale.balance, 2) > 0n
                                        ? 'Saldo a crédito'
                                        : 'Vuelto'}
                                </dt>
                                <dd className="text-xl font-semibold text-success tabular-nums">
                                    {formatMoney(
                                        toScaled(lastSale.balance, 2) > 0n
                                            ? lastSale.balance
                                            : lastSale.change,
                                    )}
                                </dd>
                            </div>
                        </dl>
                        <DialogFooter className="sm:justify-between">
                            <Button variant="outline" asChild>
                                <Link href={sales.show(lastSale.id)}>
                                    Ver venta
                                </Link>
                            </Button>
                            <Button
                                autoFocus
                                onClick={() => {
                                    setLastSale(null);
                                    searchRef.current?.focus();
                                }}
                            >
                                Nueva venta
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

function TotalRow({
    label,
    value,
    muted = false,
}: {
    label: string;
    value: string;
    muted?: boolean;
}) {
    return (
        <div className="flex items-center justify-between">
            <span className="text-muted-foreground">{label}</span>
            <span
                className={
                    muted
                        ? 'text-muted-foreground tabular-nums'
                        : 'tabular-nums'
                }
            >
                {muted ? '−' : ''}
                {formatMoney(value)}
            </span>
        </div>
    );
}

Pos.layout = {
    breadcrumbs: [
        { title: 'Ventas', href: sales.index() },
        { title: 'Punto de venta', href: sales.pos() },
    ],
};
