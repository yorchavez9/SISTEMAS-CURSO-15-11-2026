import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowDownUp, LoaderCircle, Lock } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    countTotal,
    DenominationCount,
} from '@/components/sales/denomination-count';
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
import { Switch } from '@/components/ui/switch';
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
import { formatMoney } from '@/lib/money';
import { centsToString, toScaled } from '@/lib/sale-calculator';
import cash from '@/routes/cash';
import sales from '@/routes/sales';
import type { CashMovementRow, CashSessionDetail, CashSummary } from '@/types';

export default function CashSessionShow({
    session,
    summary,
    movements,
    manualTypes,
    denominations,
    can,
}: {
    session: CashSessionDetail;
    summary: CashSummary;
    movements: CashMovementRow[];
    manualTypes: { value: string; label: string }[];
    denominations: string[];
    can: { move: boolean; close: boolean };
}) {
    const [dialog, setDialog] = useState<'move' | 'close' | null>(null);
    const open = session.status === 'abierta';

    return (
        <>
            <Head title={`Turno ${session.code}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Turno ${session.code}`}
                    description={`${session.register} · ${session.establishment} · ${session.opener}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={cash.index()}>Volver</Link>
                            </Button>
                            {can.move && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog('move')}
                                >
                                    <ArrowDownUp /> Ingreso / egreso
                                </Button>
                            )}
                            {can.close && (
                                <Button onClick={() => setDialog('close')}>
                                    <Lock /> Cerrar caja
                                </Button>
                            )}
                        </>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Stat label="Estado">
                        <StatusBadge tone={open ? 'success' : 'neutral'}>
                            {open ? 'Abierta' : 'Cerrada'}
                        </StatusBadge>
                        <div className="mt-1 text-xs text-muted-foreground">
                            {formatDateTime(session.opened_at)}
                            {session.closed_at &&
                                ` → ${formatDateTime(session.closed_at)}`}
                        </div>
                    </Stat>
                    <Stat label="Monto inicial">
                        <Money
                            amount={session.opening_amount}
                            className="text-xl font-semibold"
                        />
                    </Stat>
                    <Stat label="Efectivo esperado">
                        <Money
                            amount={
                                open
                                    ? summary.expected_cash
                                    : session.expected_cash
                            }
                            className="text-xl font-semibold"
                        />
                    </Stat>
                    <Stat label={open ? 'Contado' : 'Contado / diferencia'}>
                        {open ? (
                            <span className="text-muted-foreground">
                                Al cerrar
                            </span>
                        ) : (
                            <div className="flex items-baseline gap-2">
                                <Money
                                    amount={session.counted_cash}
                                    className="text-xl font-semibold"
                                />
                                <Money
                                    amount={session.difference}
                                    className={
                                        Number(session.difference) === 0
                                            ? 'text-sm text-success'
                                            : 'text-sm text-destructive'
                                    }
                                />
                            </div>
                        )}
                    </Stat>
                </div>

                {!open && session.difference_reason && (
                    <Alert>
                        <AlertTitle>Motivo de la diferencia</AlertTitle>
                        <AlertDescription>
                            {session.difference_reason}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
                    <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Fecha</TableHead>
                                    <TableHead>Tipo</TableHead>
                                    <TableHead>Concepto</TableHead>
                                    <TableHead>Medio</TableHead>
                                    <TableHead className="text-right">
                                        Importe
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {movements.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={5}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            Sin movimientos todavía.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {movements.map((m) => (
                                    <TableRow key={m.id}>
                                        <TableCell className="text-sm whitespace-nowrap tabular-nums">
                                            {formatDateTime(m.created_at)}
                                        </TableCell>
                                        <TableCell>{m.type_label}</TableCell>
                                        <TableCell className="max-w-72">
                                            {m.sale_id ? (
                                                <Link
                                                    href={sales.show(m.sale_id)}
                                                    className="hover:underline"
                                                >
                                                    {m.concept}
                                                </Link>
                                            ) : (
                                                m.concept
                                            )}
                                            <div className="text-xs text-muted-foreground">
                                                {m.user}
                                            </div>
                                        </TableCell>
                                        <TableCell>{m.method}</TableCell>
                                        <TableCell
                                            className={
                                                Number(m.amount) < 0
                                                    ? 'text-right text-destructive'
                                                    : 'text-right'
                                            }
                                        >
                                            <Money amount={m.amount} />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>

                    <div className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Por medio de pago
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                {summary.by_method.length === 0 && (
                                    <p className="text-muted-foreground">
                                        Sin cobros.
                                    </p>
                                )}
                                {summary.by_method.map((row) => (
                                    <div
                                        key={row.method}
                                        className="flex justify-between"
                                    >
                                        <span>
                                            {row.method}
                                            {!row.affects_cash && (
                                                <span className="text-xs text-muted-foreground">
                                                    {' '}
                                                    · no suma a caja
                                                </span>
                                            )}
                                        </span>
                                        <Money amount={row.total} />
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Por tipo
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                {summary.by_type.map((row) => (
                                    <div
                                        key={row.type}
                                        className="flex justify-between"
                                    >
                                        <span>{row.label}</span>
                                        <Money amount={row.total} />
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                        {session.counts.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Arqueos
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-1 text-sm">
                                    {session.counts.map((c) => (
                                        <div
                                            key={`${c.stage}-${c.denomination}`}
                                            className="flex justify-between"
                                        >
                                            <span className="text-muted-foreground">
                                                {c.stage === 'apertura'
                                                    ? 'Apertura'
                                                    : 'Cierre'}{' '}
                                                · {formatMoney(c.denomination)}{' '}
                                                × {c.quantity}
                                            </span>
                                            <Money amount={c.subtotal} />
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>

            {dialog === 'move' && (
                <MovementDialog
                    sessionId={session.id}
                    types={manualTypes}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'close' && (
                <CloseDialog
                    sessionId={session.id}
                    expected={summary.expected_cash}
                    denominations={denominations}
                    onClose={() => setDialog(null)}
                />
            )}
        </>
    );
}

function Stat({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <Card className="gap-1 py-4">
            <CardContent>
                <div className="text-sm text-muted-foreground">{label}</div>
                <div className="mt-1">{children}</div>
            </CardContent>
        </Card>
    );
}

function MovementDialog({
    sessionId,
    types,
    onClose,
}: {
    sessionId: number;
    types: { value: string; label: string }[];
    onClose: () => void;
}) {
    const form = useForm({
        type: types[0]?.value ?? '',
        amount: '',
        concept: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(cash.sessions.movement.url(sessionId), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Ingreso o egreso de efectivo</DialogTitle>
                        <DialogDescription>
                            Queda registrado en el turno y no se puede editar.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="mv-type">Tipo</Label>
                            <Select
                                value={form.data.type}
                                onValueChange={(v) => form.setData('type', v)}
                            >
                                <SelectTrigger id="mv-type" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {types.map((t) => (
                                        <SelectItem
                                            key={t.value}
                                            value={t.value}
                                        >
                                            {t.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.type} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="mv-amount">Monto</Label>
                            <Input
                                id="mv-amount"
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
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="mv-concept">Concepto</Label>
                        <Input
                            id="mv-concept"
                            value={form.data.concept}
                            onChange={(e) =>
                                form.setData('concept', e.target.value)
                            }
                            placeholder="Ej.: pago de movilidad, depósito al banco"
                            required
                        />
                        <InputError
                            message={
                                form.errors.concept ??
                                (form.errors as Record<string, string>)
                                    .cash_session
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
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Registrar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function CloseDialog({
    sessionId,
    expected,
    denominations,
    onClose,
}: {
    sessionId: number;
    expected: string;
    denominations: string[];
    onClose: () => void;
}) {
    const [detailed, setDetailed] = useState(true);
    const [counts, setCounts] = useState<Record<string, string>>({});
    const form = useForm({
        counted_cash: '',
        difference_reason: '',
        notes: '',
    });
    const counted = detailed
        ? countTotal(denominations, counts)
        : form.data.counted_cash || '0';
    const difference = toScaled(counted, 2) - toScaled(expected, 2);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            counted_cash: detailed ? null : data.counted_cash || '0',
            counts: detailed ? counts : null,
        }));
        form.post(cash.sessions.close.url(sessionId), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Cerrar caja</DialogTitle>
                        <DialogDescription>
                            Cuenta el efectivo físico. Si no coincide con lo
                            esperado, explica el motivo.
                        </DialogDescription>
                    </DialogHeader>
                    <label className="flex items-center gap-2 text-sm">
                        <Switch
                            checked={detailed}
                            onCheckedChange={setDetailed}
                        />{' '}
                        Contar por denominación
                    </label>
                    {detailed ? (
                        <DenominationCount
                            denominations={denominations}
                            counts={counts}
                            onChange={setCounts}
                        />
                    ) : (
                        <div className="grid gap-2">
                            <Label htmlFor="close-counted">
                                Efectivo contado
                            </Label>
                            <Input
                                id="close-counted"
                                inputMode="decimal"
                                value={form.data.counted_cash}
                                onChange={(e) =>
                                    form.setData('counted_cash', e.target.value)
                                }
                                className="text-right tabular-nums"
                                autoFocus
                            />
                        </div>
                    )}
                    <InputError message={form.errors.counted_cash} />
                    <dl className="grid grid-cols-3 gap-3 rounded-md bg-muted/50 p-3 text-sm">
                        <div>
                            <dt className="text-muted-foreground">Esperado</dt>
                            <dd className="font-semibold tabular-nums">
                                {formatMoney(expected)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Contado</dt>
                            <dd className="font-semibold tabular-nums">
                                {formatMoney(counted)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Diferencia
                            </dt>
                            <dd
                                className={
                                    difference === 0n
                                        ? 'font-semibold text-success tabular-nums'
                                        : 'font-semibold text-destructive tabular-nums'
                                }
                            >
                                {formatMoney(centsToString(difference))}
                            </dd>
                        </div>
                    </dl>
                    {difference !== 0n && (
                        <div className="grid gap-2">
                            <Label htmlFor="close-reason">
                                Motivo de la diferencia
                            </Label>
                            <Textarea
                                id="close-reason"
                                value={form.data.difference_reason}
                                onChange={(e) =>
                                    form.setData(
                                        'difference_reason',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={form.errors.difference_reason}
                            />
                        </div>
                    )}
                    <InputError
                        message={
                            (form.errors as Record<string, string>).cash_session
                        }
                    />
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
                            Cerrar turno
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

CashSessionShow.layout = {
    breadcrumbs: [{ title: 'Caja', href: cash.index() }],
};
