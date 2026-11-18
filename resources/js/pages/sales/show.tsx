import { Head, Link, useForm } from '@inertiajs/react';
import { Ban, HandCoins, LoaderCircle, Truck } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    DocumentStatusBadge,
    SaleStatusBadge,
} from '@/components/sales/sale-badges';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/dates';
import { formatQuantity } from '@/lib/quantity';
import billing from '@/routes/billing';
import sales from '@/routes/sales';
import type { SaleDetail } from '@/types';

type Method = {
    id: number;
    name: string;
    gives_change: boolean;
    requires_reference: boolean;
};

export default function SaleShow({
    sale,
    paymentMethods,
    voidReasonMinLength,
    document,
    can,
}: {
    sale: SaleDetail;
    paymentMethods: Method[];
    voidReasonMinLength: number;
    document: {
        id: number;
        number: string;
        status: string;
        status_label: string;
    } | null;
    can: { void: boolean; collect: boolean; guide: boolean };
}) {
    const [dialog, setDialog] = useState<'void' | 'collect' | null>(null);
    const t = sale.totals;

    return (
        <>
            <Head title={`Venta ${sale.code}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Venta ${sale.code}`}
                    description={`${sale.document_kind_label} · ${sale.payment_condition_label} · ${formatDateTime(sale.issued_at)}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={sales.index()}>Volver</Link>
                            </Button>
                            {can.guide && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={billing.guides.create({
                                            query: { venta: sale.id },
                                        })}
                                    >
                                        <Truck /> Guía de remisión
                                    </Link>
                                </Button>
                            )}
                            {can.void && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog('void')}
                                >
                                    <Ban /> Anular
                                </Button>
                            )}
                            {can.collect && (
                                <Button onClick={() => setDialog('collect')}>
                                    <HandCoins /> Registrar cobro
                                </Button>
                            )}
                        </>
                    }
                />

                {sale.status === 'anulada' && (
                    <Alert variant="destructive">
                        <Ban />
                        <AlertTitle>
                            Venta anulada el {formatDateTime(sale.voided_at)}
                        </AlertTitle>
                        <AlertDescription>{sale.void_reason}</AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardContent className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                        <Field label="Estado">
                            <div className="flex flex-wrap gap-2">
                                <SaleStatusBadge
                                    status={sale.status}
                                    paymentStatus={sale.payment_status}
                                />
                                {sale.status === 'completada' && (
                                    <DocumentStatusBadge
                                        status={sale.document_status}
                                    />
                                )}
                            </div>
                        </Field>
                        <Field label="Cliente">
                            <div className="font-medium">
                                {sale.customer.name}
                            </div>
                            <div className="text-muted-foreground">
                                {sale.customer.document}
                            </div>
                        </Field>
                        <Field label="Comprobante electrónico">
                            {document ? (
                                <Link
                                    href={billing.show(document.id)}
                                    className="font-mono hover:underline"
                                >
                                    {document.number}
                                </Link>
                            ) : (
                                <span className="text-muted-foreground">
                                    No aplica
                                </span>
                            )}
                            {document && (
                                <div className="text-muted-foreground">
                                    {document.status_label}
                                </div>
                            )}
                        </Field>
                        <Field label="Vendedor">{sale.seller}</Field>
                        <Field label="Sucursal / almacén">
                            {sale.establishment} · {sale.warehouse}
                        </Field>
                    </CardContent>
                </Card>

                <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-10">#</TableHead>
                                <TableHead>Producto</TableHead>
                                <TableHead className="text-right">
                                    Cant.
                                </TableHead>
                                <TableHead className="text-right">
                                    P. unit.
                                </TableHead>
                                <TableHead className="text-right">
                                    Desc.
                                </TableHead>
                                <TableHead className="text-right">
                                    Valor venta
                                </TableHead>
                                <TableHead className="text-right">
                                    IGV
                                </TableHead>
                                <TableHead className="text-right">
                                    Total
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {sale.items.map((item) => (
                                <TableRow key={item.id}>
                                    <TableCell className="text-muted-foreground">
                                        {item.line}
                                    </TableCell>
                                    <TableCell>
                                        <div className="font-medium">
                                            {item.description}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            <span className="font-mono">
                                                {item.code}
                                            </span>{' '}
                                            · {item.unit}
                                            {item.igv_affectation !== '10' &&
                                                ` · Afect. ${item.igv_affectation}`}
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {formatQuantity(item.quantity)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Money amount={item.unit_price} />
                                    </TableCell>
                                    <TableCell className="text-right text-muted-foreground">
                                        {Number(item.discount) > 0 ? (
                                            <Money amount={item.discount} />
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Money amount={item.base} />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Money amount={item.igv} />
                                    </TableCell>
                                    <TableCell className="text-right font-medium">
                                        <Money amount={item.total} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Pagos
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {sale.payments.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Sin pagos registrados.
                                    </p>
                                ) : (
                                    <div className="divide-y text-sm">
                                        {sale.payments.map((p) => (
                                            <div
                                                key={p.id}
                                                className="flex flex-wrap items-center justify-between gap-2 py-2"
                                            >
                                                <div>
                                                    <div className="font-medium">
                                                        {p.method}
                                                        {p.status ===
                                                            'anulado' && (
                                                            <StatusBadge
                                                                tone="danger"
                                                                className="ml-2"
                                                            >
                                                                Anulado
                                                            </StatusBadge>
                                                        )}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {formatDateTime(
                                                            p.paid_at,
                                                        )}{' '}
                                                        · {p.user}
                                                        {p.reference &&
                                                            ` · Ref. ${p.reference}`}
                                                        {p.received &&
                                                            ` · Recibido S/ ${p.received} · Vuelto S/ ${p.change}`}
                                                    </div>
                                                </div>
                                                <Money
                                                    amount={p.amount}
                                                    className="font-medium"
                                                />
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                        {sale.installments.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Cuotas
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="divide-y text-sm">
                                        {sale.installments.map((q) => (
                                            <div
                                                key={q.number}
                                                className="grid grid-cols-[3rem_1fr_auto_auto] items-center gap-3 py-2"
                                            >
                                                <span className="text-muted-foreground">
                                                    N.º {q.number}
                                                </span>
                                                <span>
                                                    Vence{' '}
                                                    {q.due_date
                                                        .split('-')
                                                        .reverse()
                                                        .join('/')}
                                                </span>
                                                <StatusBadge
                                                    tone={
                                                        q.status === 'pagada'
                                                            ? 'success'
                                                            : q.status ===
                                                                'anulada'
                                                              ? 'neutral'
                                                              : 'warning'
                                                    }
                                                >
                                                    {q.status === 'pagada'
                                                        ? 'Pagada'
                                                        : q.status === 'parcial'
                                                          ? `Pagado S/ ${q.paid}`
                                                          : q.status ===
                                                              'anulada'
                                                            ? 'Anulada'
                                                            : 'Pendiente'}
                                                </StatusBadge>
                                                <Money
                                                    amount={q.amount}
                                                    className="font-medium"
                                                />
                                            </div>
                                        ))}
                                    </div>
                                </CardContent>
                            </Card>
                        )}
                        {sale.notes && (
                            <p className="text-sm text-muted-foreground">
                                Observaciones: {sale.notes}
                            </p>
                        )}
                    </div>

                    <Card>
                        <CardContent className="space-y-2 text-sm">
                            <Row label="Op. gravadas" value={t.op_gravadas} />
                            {Number(t.op_exoneradas) > 0 && (
                                <Row
                                    label="Op. exoneradas"
                                    value={t.op_exoneradas}
                                />
                            )}
                            {Number(t.op_inafectas) > 0 && (
                                <Row
                                    label="Op. inafectas"
                                    value={t.op_inafectas}
                                />
                            )}
                            {Number(t.op_exportacion) > 0 && (
                                <Row
                                    label="Exportación"
                                    value={t.op_exportacion}
                                />
                            )}
                            <Row
                                label={`IGV (${Number(sale.igv_rate)} %)`}
                                value={t.igv}
                            />
                            {Number(t.icbper) > 0 && (
                                <Row label="ICBPER" value={t.icbper} />
                            )}
                            {Number(t.total_discount) > 0 && (
                                <Row
                                    label="Descuentos incluidos"
                                    value={t.total_discount}
                                />
                            )}
                            <div className="flex items-baseline justify-between border-t pt-2">
                                <span className="font-medium">Total</span>
                                <Money
                                    amount={t.total}
                                    className="text-2xl font-semibold"
                                />
                            </div>
                            <Row label="Pagado" value={t.paid} />
                            {Number(t.balance) > 0 && (
                                <div className="flex justify-between font-medium text-warning-foreground dark:text-warning">
                                    <span>Saldo</span>
                                    <Money amount={t.balance} />
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            {dialog === 'void' && (
                <VoidDialog
                    sale={sale}
                    minLength={voidReasonMinLength}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'collect' && (
                <CollectDialog
                    sale={sale}
                    methods={paymentMethods}
                    onClose={() => setDialog(null)}
                />
            )}
        </>
    );
}

function Field({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="space-y-1">
            <div className="text-muted-foreground">{label}</div>
            <div>{children}</div>
        </div>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between">
            <span className="text-muted-foreground">{label}</span>
            <Money amount={value} />
        </div>
    );
}

function VoidDialog({
    sale,
    minLength,
    onClose,
}: {
    sale: SaleDetail;
    minLength: number;
    onClose: () => void;
}) {
    const form = useForm({ reason: '' });
    const errors = form.errors as Record<string, string>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(sales.void.url(sale.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Anular la venta {sale.code}</DialogTitle>
                        <DialogDescription>
                            Se devolverá el stock al almacén y el dinero cobrado
                            saldrá de la caja. Esta acción no se puede deshacer.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="void-reason">Motivo</Label>
                        <Textarea
                            id="void-reason"
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                            required
                            minLength={minLength}
                            autoFocus
                        />
                        <InputError
                            message={
                                errors.reason ?? errors.sale ?? errors.items
                            }
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={form.processing}
                        >
                            {form.processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Anular venta
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function CollectDialog({
    sale,
    methods,
    onClose,
}: {
    sale: SaleDetail;
    methods: Method[];
    onClose: () => void;
}) {
    const cash = methods.find((m) => m.gives_change) ?? methods[0];
    const form = useForm({
        payment_method_id: cash ? String(cash.id) : '',
        amount: sale.totals.balance,
        received_amount: '',
        reference: '',
    });
    const method = methods.find(
        (m) => String(m.id) === form.data.payment_method_id,
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(sales.collect.url(sale.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Registrar cobro</DialogTitle>
                        <DialogDescription>
                            Saldo pendiente: S/ {sale.totals.balance}. El cobro
                            entra a tu turno de caja y se aplica a las cuotas en
                            orden de vencimiento.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="collect-method">Medio de pago</Label>
                        <Select
                            value={form.data.payment_method_id}
                            onValueChange={(v) =>
                                form.setData('payment_method_id', v)
                            }
                        >
                            <SelectTrigger
                                id="collect-method"
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {methods.map((m) => (
                                    <SelectItem key={m.id} value={String(m.id)}>
                                        {m.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.payment_method_id} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="collect-amount">Monto</Label>
                            <Input
                                id="collect-amount"
                                inputMode="decimal"
                                value={form.data.amount}
                                onChange={(e) =>
                                    form.setData('amount', e.target.value)
                                }
                                className="text-right tabular-nums"
                                required
                            />
                            <InputError message={form.errors.amount} />
                        </div>
                        {method?.gives_change ? (
                            <div className="grid gap-2">
                                <Label htmlFor="collect-received">
                                    Recibido
                                </Label>
                                <Input
                                    id="collect-received"
                                    inputMode="decimal"
                                    placeholder={form.data.amount}
                                    value={form.data.received_amount}
                                    onChange={(e) =>
                                        form.setData(
                                            'received_amount',
                                            e.target.value,
                                        )
                                    }
                                    className="text-right tabular-nums"
                                />
                                <InputError
                                    message={form.errors.received_amount}
                                />
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="collect-reference">
                                    Referencia
                                    {method?.requires_reference ? ' *' : ''}
                                </Label>
                                <Input
                                    id="collect-reference"
                                    value={form.data.reference}
                                    onChange={(e) =>
                                        form.setData(
                                            'reference',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.reference} />
                            </div>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Registrar cobro
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

SaleShow.layout = {
    breadcrumbs: [{ title: 'Ventas', href: sales.index() }],
};
