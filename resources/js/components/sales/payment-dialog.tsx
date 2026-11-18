import { addDays, format } from 'date-fns';
import { LoaderCircle, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { SendMode } from '@/types/sales';
import { formatMoney } from '@/lib/money';
import { centsToString, toScaled } from '@/lib/sale-calculator';
import type { PosPaymentMethod } from '@/types';
import { DatePicker } from '@/components/shared/date-picker';

export type PaymentRow = {
    key: number;
    payment_method_id: string;
    amount: string;
    received_amount: string;
    reference: string;
};

export type InstallmentRow = { key: number; due_date: string; amount: string };

export type PaymentSubmit = {
    payment_condition: 'contado' | 'credito';
    payments: {
        payment_method_id: number;
        amount: string;
        received_amount: string | null;
        reference: string | null;
    }[];
    installments: { due_date: string; amount: string }[];
    send_mode: SendMode | null;
};

/** Opciones de envío a SUNAT por tipo (como la colección: enviar_automatico, solo_registro). */
const SEND_MODES: Record<
    string,
    { value: SendMode; label: string; hint: string }[]
> = {
    boleta: [
        {
            value: 'automatico',
            label: 'Envío individual',
            hint: 'Se envía a SUNAT al instante.',
        },
        {
            value: 'resumen',
            label: 'Resumen diario',
            hint: 'Se registra y va a SUNAT con el resumen del día.',
        },
        {
            value: 'manual',
            label: 'Envío manual',
            hint: 'Se registra listo para enviar; lo envías después desde Comprobantes.',
        },
    ],
    factura: [
        {
            value: 'automatico',
            label: 'Envío directo',
            hint: 'Se envía a SUNAT al instante.',
        },
        {
            value: 'manual',
            label: 'Envío manual',
            hint: 'Se registra listo para enviar; lo envías después desde Comprobantes.',
        },
    ],
};

let nextKey = 1;
const key = () => nextKey++;

/** Reparte $cents en n cuotas iguales; el residuo va a la última. */
function splitInstallments(
    cents: bigint,
    count: number,
    everyDays: number,
): InstallmentRow[] {
    if (count < 1 || cents <= 0n) {
        return [];
    }

    const base = cents / BigInt(count);
    const today = new Date();

    return Array.from({ length: count }, (_, i) => ({
        key: key(),
        due_date: format(addDays(today, everyDays * (i + 1)), 'yyyy-MM-dd'),
        amount: centsToString(
            i === count - 1 ? cents - base * BigInt(count - 1) : base,
        ),
    }));
}

export function PaymentDialog({
    total,
    methods,
    canCollect,
    canCredit,
    allowCredit,
    maxInstallments,
    intervalDays,
    quickAmounts,
    processing,
    errors,
    onSubmit,
    onClose,
    documentKind,
    sendModeChoice,
    defaultSendMode,
}: {
    total: string;
    methods: PosPaymentMethod[];
    canCollect: boolean;
    canCredit: boolean;
    /** Preferencias de la empresa. */
    allowCredit: boolean;
    maxInstallments: number;
    intervalDays: number;
    quickAmounts: string[];
    processing: boolean;
    errors: Record<string, string>;
    onSubmit: (data: PaymentSubmit) => void;
    onClose: () => void;
    /** factura | boleta | nota_venta */
    documentKind: string;
    sendModeChoice: boolean;
    defaultSendMode: SendMode | null;
}) {
    const cash = methods.find((m) => m.gives_change) ?? methods[0];
    const totalCents = toScaled(total, 2);
    const sendModes = sendModeChoice ? (SEND_MODES[documentKind] ?? []) : [];
    const [sendMode, setSendMode] = useState<SendMode | null>(
        sendModes.some((m) => m.value === defaultSendMode)
            ? defaultSendMode
            : (sendModes[0]?.value ?? null),
    );
    const [condition, setCondition] = useState<'contado' | 'credito'>(
        canCollect || !allowCredit ? 'contado' : 'credito',
    );
    const [payments, setPayments] = useState<PaymentRow[]>(
        canCollect && cash
            ? [
                  {
                      key: key(),
                      payment_method_id: String(cash.id),
                      amount: total,
                      received_amount: '',
                      reference: '',
                  },
              ]
            : [],
    );
    const [count, setCount] = useState('1');
    const [everyDays, setEveryDays] = useState(String(intervalDays));
    const [installments, setInstallments] = useState<InstallmentRow[]>([]);

    const methodOf = (row: PaymentRow) =>
        methods.find((m) => String(m.id) === row.payment_method_id);
    const paid = payments.reduce((c, p) => c + toScaled(p.amount, 2), 0n);
    const remaining = totalCents - paid;
    const change = payments.reduce((c, p) => {
        const received = toScaled(p.received_amount, 2);
        const amount = toScaled(p.amount, 2);

        return methodOf(p)?.gives_change && received > amount
            ? c + received - amount
            : c;
    }, 0n);
    const installmentsSum = installments.reduce(
        (c, q) => c + toScaled(q.amount, 2),
        0n,
    );

    const problem = useMemo(() => {
        if (condition === 'contado') {
            if (!canCollect) {
                return 'Abre tu turno de caja para cobrar al contado.';
            }

            if (remaining !== 0n) {
                return remaining > 0n
                    ? `Falta asignar ${formatMoney(centsToString(remaining))}.`
                    : `Los pagos exceden el total en ${formatMoney(centsToString(-remaining))}. El vuelto se indica en «Recibido».`;
            }

            return null;
        }

        if (!canCredit) {
            return 'Para vender al crédito elige un cliente identificado.';
        }

        if (paid > 0n && !canCollect) {
            return 'El pago inicial requiere un turno de caja abierto.';
        }

        if (remaining <= 0n) {
            return 'El pago inicial cubre todo: registra la venta al contado.';
        }

        if (installments.length > maxInstallments) {
            return `Se permiten como máximo ${maxInstallments} cuotas.`;
        }

        if (installments.length === 0) {
            return 'Genera las cuotas del crédito.';
        }

        if (installmentsSum !== remaining) {
            return `Las cuotas suman ${formatMoney(centsToString(installmentsSum))} y deben sumar ${formatMoney(centsToString(remaining))}.`;
        }

        return null;
    }, [
        condition,
        canCollect,
        remaining,
        canCredit,
        paid,
        installments.length,
        installmentsSum,
    ]);

    const setRow = (rowKey: number, changes: Partial<PaymentRow>) =>
        setPayments((rows) =>
            rows.map((r) => (r.key === rowKey ? { ...r, ...changes } : r)),
        );

    const addRow = () => {
        const other = methods.find((m) => !m.gives_change) ?? methods[0];

        if (!other) {
            return;
        }

        setPayments((rows) => [
            ...rows,
            {
                key: key(),
                payment_method_id: String(other.id),
                amount: remaining > 0n ? centsToString(remaining) : '',
                received_amount: '',
                reference: '',
            },
        ]);
    };

    const switchCondition = (value: string) => {
        if (value !== 'contado' && value !== 'credito') {
            return;
        }

        setCondition(value);

        if (value === 'credito') {
            setPayments([]);
            setInstallments(
                splitInstallments(
                    totalCents,
                    Number(count) || 1,
                    Number(everyDays) || intervalDays,
                ),
            );
        } else if (cash) {
            setInstallments([]);
            setPayments([
                {
                    key: key(),
                    payment_method_id: String(cash.id),
                    amount: total,
                    received_amount: '',
                    reference: '',
                },
            ]);
        }
    };

    const quickReceived = useMemo(() => {
        const totalNumber = Number(total);
        const options = quickAmounts
            .filter((v) => Number(v) > totalNumber)
            .sort((a, b) => Number(a) - Number(b))
            .slice(0, 3);

        return [total, ...options];
    }, [total, quickAmounts]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (problem) {
            return;
        }

        onSubmit({
            payment_condition: condition,
            payments: payments
                .filter((p) => toScaled(p.amount, 2) > 0n)
                .map((p) => ({
                    payment_method_id: Number(p.payment_method_id),
                    amount: p.amount,
                    received_amount:
                        methodOf(p)?.gives_change && p.received_amount !== ''
                            ? p.received_amount
                            : null,
                    reference: p.reference.trim() || null,
                })),
            installments:
                condition === 'credito'
                    ? installments.map((q) => ({
                          due_date: q.due_date,
                          amount: q.amount,
                      }))
                    : [],
            send_mode: sendModes.length > 0 ? sendMode : null,
        });
    };

    const serverError =
        Object.entries(errors).find(([k]) => k !== 'items')?.[1] ??
        errors.items;

    return (
        <Dialog open onOpenChange={(open) => !open && !processing && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>Cobrar {formatMoney(total)}</DialogTitle>
                        <DialogDescription>
                            Registra uno o varios pagos. Solo el efectivo da
                            vuelto.
                        </DialogDescription>
                    </DialogHeader>

                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={condition}
                        onValueChange={switchCondition}
                        className="w-full"
                    >
                        <ToggleGroupItem value="contado" className="flex-1">
                            Contado
                        </ToggleGroupItem>
                        {allowCredit && (
                            <ToggleGroupItem value="credito" className="flex-1">
                                Crédito
                            </ToggleGroupItem>
                        )}
                    </ToggleGroup>

                    {sendModes.length > 0 && (
                        <div className="space-y-2">
                            <Label>Envío a SUNAT</Label>
                            <ToggleGroup
                                type="single"
                                variant="outline"
                                value={sendMode ?? ''}
                                onValueChange={(value) =>
                                    value && setSendMode(value as SendMode)
                                }
                                className="w-full"
                            >
                                {sendModes.map((mode) => (
                                    <ToggleGroupItem
                                        key={mode.value}
                                        value={mode.value}
                                        className="flex-1"
                                    >
                                        {mode.label}
                                    </ToggleGroupItem>
                                ))}
                            </ToggleGroup>
                            <p className="text-xs text-muted-foreground">
                                {
                                    sendModes.find((m) => m.value === sendMode)
                                        ?.hint
                                }
                            </p>
                        </div>
                    )}

                    <div className="space-y-3">
                        {condition === 'credito' && (
                            <Label className="text-muted-foreground">
                                Pago inicial (opcional)
                            </Label>
                        )}
                        {payments.map((row, index) => {
                            const method = methodOf(row);

                            return (
                                <div
                                    key={row.key}
                                    className="grid gap-2 rounded-lg bg-muted/40 p-3 sm:grid-cols-[1fr_8rem_8rem_auto] sm:items-end"
                                >
                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor={`pm-${row.key}`}
                                            className="text-xs"
                                        >
                                            Medio de pago
                                        </Label>
                                        <Select
                                            value={row.payment_method_id}
                                            onValueChange={(v) =>
                                                setRow(row.key, {
                                                    payment_method_id: v,
                                                })
                                            }
                                        >
                                            <SelectTrigger
                                                id={`pm-${row.key}`}
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {methods.map((m) => (
                                                    <SelectItem
                                                        key={m.id}
                                                        value={String(m.id)}
                                                    >
                                                        {m.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor={`amount-${row.key}`}
                                            className="text-xs"
                                        >
                                            Importe
                                        </Label>
                                        <Input
                                            id={`amount-${row.key}`}
                                            inputMode="decimal"
                                            value={row.amount}
                                            onChange={(e) =>
                                                setRow(row.key, {
                                                    amount: e.target.value,
                                                })
                                            }
                                            className="text-right tabular-nums"
                                        />
                                    </div>
                                    {method?.gives_change ? (
                                        <div className="grid gap-1.5">
                                            <Label
                                                htmlFor={`received-${row.key}`}
                                                className="text-xs"
                                            >
                                                Recibido
                                            </Label>
                                            <Input
                                                id={`received-${row.key}`}
                                                inputMode="decimal"
                                                placeholder={row.amount}
                                                value={row.received_amount}
                                                onChange={(e) =>
                                                    setRow(row.key, {
                                                        received_amount:
                                                            e.target.value,
                                                    })
                                                }
                                                className="text-right tabular-nums"
                                                autoFocus={index === 0}
                                            />
                                        </div>
                                    ) : (
                                        <div className="grid gap-1.5">
                                            <Label
                                                htmlFor={`ref-${row.key}`}
                                                className="text-xs"
                                            >
                                                Referencia
                                                {method?.requires_reference
                                                    ? ' *'
                                                    : ''}
                                            </Label>
                                            <Input
                                                id={`ref-${row.key}`}
                                                value={row.reference}
                                                placeholder="N.º operación"
                                                onChange={(e) =>
                                                    setRow(row.key, {
                                                        reference:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                    )}
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Quitar pago"
                                        onClick={() =>
                                            setPayments((rows) =>
                                                rows.filter(
                                                    (r) => r.key !== row.key,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                    {method?.gives_change &&
                                        index === 0 &&
                                        condition === 'contado' && (
                                            <div className="flex flex-wrap gap-2 sm:col-span-4">
                                                {quickReceived.map((value) => (
                                                    <Button
                                                        key={value}
                                                        type="button"
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() =>
                                                            setRow(row.key, {
                                                                received_amount:
                                                                    value,
                                                            })
                                                        }
                                                    >
                                                        {value === total
                                                            ? 'Exacto'
                                                            : formatMoney(
                                                                  value,
                                                              )}
                                                    </Button>
                                                ))}
                                            </div>
                                        )}
                                </div>
                            );
                        })}
                        {canCollect && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addRow}
                            >
                                <Plus /> Agregar medio de pago
                            </Button>
                        )}
                    </div>

                    {condition === 'credito' && (
                        <div className="space-y-3 rounded-lg bg-muted/40 p-3">
                            <div className="flex flex-wrap items-end gap-3">
                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="inst-count"
                                        className="text-xs"
                                    >
                                        Cuotas
                                    </Label>
                                    <Input
                                        id="inst-count"
                                        type="number"
                                        min={1}
                                        max={maxInstallments}
                                        value={count}
                                        onChange={(e) =>
                                            setCount(e.target.value)
                                        }
                                        className="w-20"
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="inst-days"
                                        className="text-xs"
                                    >
                                        Cada (días)
                                    </Label>
                                    <Input
                                        id="inst-days"
                                        type="number"
                                        min={1}
                                        max={365}
                                        value={everyDays}
                                        onChange={(e) =>
                                            setEveryDays(e.target.value)
                                        }
                                        className="w-24"
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() =>
                                        setInstallments(
                                            splitInstallments(
                                                remaining,
                                                Number(count) || 1,
                                                Number(everyDays) ||
                                                    intervalDays,
                                            ),
                                        )
                                    }
                                >
                                    Generar cuotas
                                </Button>
                            </div>
                            {installments.map((q, index) => (
                                <div
                                    key={q.key}
                                    className="grid grid-cols-[3rem_1fr_8rem] items-center gap-2 text-sm"
                                >
                                    <span className="text-muted-foreground">
                                        N.º {index + 1}
                                    </span>
                                    <DatePicker
                                        aria-label={`Vencimiento de la cuota ${index + 1}`}
                                        value={q.due_date}
                                        onChange={(value) =>
                                            setInstallments((rows) =>
                                                rows.map((r) =>
                                                    r.key === q.key
                                                        ? {
                                                              ...r,
                                                              due_date: value,
                                                          }
                                                        : r,
                                                ),
                                            )
                                        }
                                    />
                                    <Input
                                        inputMode="decimal"
                                        aria-label={`Monto de la cuota ${index + 1}`}
                                        value={q.amount}
                                        className="text-right tabular-nums"
                                        onChange={(e) =>
                                            setInstallments((rows) =>
                                                rows.map((r) =>
                                                    r.key === q.key
                                                        ? {
                                                              ...r,
                                                              amount: e.target
                                                                  .value,
                                                          }
                                                        : r,
                                                ),
                                            )
                                        }
                                    />
                                </div>
                            ))}
                        </div>
                    )}

                    <dl className="grid grid-cols-3 gap-3 rounded-md bg-muted/50 p-3 text-sm">
                        <div>
                            <dt className="text-muted-foreground">Total</dt>
                            <dd className="text-lg font-semibold tabular-nums">
                                {formatMoney(total)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                {condition === 'credito'
                                    ? 'Saldo a crédito'
                                    : 'Por asignar'}
                            </dt>
                            <dd className="text-lg font-semibold tabular-nums">
                                {formatMoney(
                                    centsToString(
                                        remaining > 0n ? remaining : 0n,
                                    ),
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Vuelto</dt>
                            <dd className="text-lg font-semibold text-success tabular-nums">
                                {formatMoney(centsToString(change))}
                            </dd>
                        </div>
                    </dl>

                    {(problem || serverError) && (
                        <Alert
                            variant={serverError ? 'destructive' : 'default'}
                        >
                            <AlertDescription>
                                {serverError ?? problem}
                            </AlertDescription>
                        </Alert>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={processing}
                        >
                            Volver
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing || problem !== null}
                            size="lg"
                        >
                            {processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Confirmar venta
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
