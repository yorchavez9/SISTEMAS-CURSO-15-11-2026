import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, LoaderCircle, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
import { formatMoney } from '@/lib/money';
import { formatQuantity } from '@/lib/quantity';
import { calculateSale, centsToString, toScaled } from '@/lib/sale-calculator';
import type { Affectation } from '@/lib/sale-calculator';
import billing from '@/routes/billing';

type Mode = 'total' | 'items' | 'amount';

type AffectedItem = {
    id: number;
    description: string;
    unit: string;
    quantity: string;
    returned: string;
    unit_price: string;
    igv_affectation: Affectation;
    total: string;
};

type Props = {
    type: '07' | '08';
    typeLabel: string;
    kind: 'credito' | 'debito';
    affected: {
        id: number;
        number: string;
        type_label: string;
        status: string;
        customer: string;
        total: string;
        credited: string;
        items: AffectedItem[];
    };
    reasons: { value: string; label: string; mode: Mode }[];
    preselect: string | null;
    refundModes: { value: string; label: string }[];
    refundDefault: string;
    affectations: { value: string; label: string }[];
    settings: { igv_rate: string; ivap_rate: string };
    blocked: string | null;
};

type ItemLine = {
    include: boolean;
    quantity: string;
    unit_price: string;
    description: string;
};

type FreeLine = {
    key: number;
    description: string;
    quantity: string;
    unit_price: string;
    affectation: Affectation;
};

let freeKey = 1;

export default function NoteCreate({
    type,
    typeLabel,
    kind,
    affected,
    reasons,
    preselect,
    refundModes,
    refundDefault,
    affectations,
    settings,
    blocked,
}: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [reasonCode, setReasonCode] = useState(
        reasons.find((r) => r.value === preselect)?.value ??
            reasons[0]?.value ??
            '',
    );
    const [reasonDescription, setReasonDescription] = useState('');
    const [refundMode, setRefundMode] = useState(refundDefault);
    const [processing, setProcessing] = useState(false);
    const defaultAffectation = affected.items[0]?.igv_affectation ?? '10';

    const [itemLines, setItemLines] = useState<Record<number, ItemLine>>(() =>
        Object.fromEntries(
            affected.items.map((i) => [
                i.id,
                {
                    include: false,
                    quantity: String(Number(i.quantity) - Number(i.returned)),
                    unit_price: String(Number(i.unit_price)),
                    description: i.description,
                },
            ]),
        ),
    );
    const [freeLines, setFreeLines] = useState<FreeLine[]>([
        {
            key: freeKey++,
            description: '',
            quantity: '1',
            unit_price: '',
            affectation: defaultAffectation,
        },
    ]);

    const reason = reasons.find((r) => r.value === reasonCode);
    const mode: Mode = reason?.mode ?? 'amount';
    const isReturn = type === '07' && reasonCode === '07';
    const available = centsToString(
        toScaled(affected.total, 2) - toScaled(affected.credited, 2),
    );

    const preview = useMemo(() => {
        if (mode === 'total') {
            return affected.total;
        }

        const lines =
            mode === 'items'
                ? affected.items
                      .filter((i) => itemLines[i.id]?.include)
                      .map((i) => ({
                          quantity: itemLines[i.id].quantity,
                          unitPrice: itemLines[i.id].unit_price,
                          affectation: i.igv_affectation,
                      }))
                : freeLines.map((l) => ({
                      quantity: l.quantity,
                      unitPrice: l.unit_price || '0',
                      affectation: l.affectation,
                  }));

        if (lines.length === 0) {
            return '0.00';
        }

        return calculateSale(
            settings.igv_rate,
            '0',
            lines,
            '0',
            settings.ivap_rate,
        ).total;
    }, [mode, affected, itemLines, freeLines, settings]);

    const exceeds =
        type === '07' && toScaled(preview, 2) > toScaled(available, 2);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setProcessing(true);

        const lines =
            mode === 'total'
                ? []
                : mode === 'items'
                  ? affected.items
                        .filter((i) => itemLines[i.id]?.include)
                        .map((i) => ({
                            source_item_id: i.id,
                            description: itemLines[i.id].description,
                            quantity: itemLines[i.id].quantity,
                            unit_price: itemLines[i.id].unit_price,
                        }))
                  : freeLines.map((l) => ({
                        description: l.description,
                        quantity: l.quantity,
                        unit_price: l.unit_price,
                        affectation: l.affectation,
                    }));

        router.post(
            billing.notes.store.url({ document: affected.id, kind }),
            {
                reason_code: reasonCode,
                reason_description: reasonDescription || null,
                refund_mode: type === '07' ? refundMode : undefined,
                lines,
            },
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    };

    const firstError =
        errors.lines ??
        errors.reason_code ??
        errors.document ??
        Object.entries(errors).find(([k]) => k.startsWith('lines.'))?.[1];

    return (
        <>
            <Head title={`${typeLabel} sobre ${affected.number}`} />
            <form
                onSubmit={submit}
                className="flex flex-1 flex-col gap-6 p-4 md:p-6"
            >
                <PageHeader
                    title={`${typeLabel} sobre ${affected.type_label} ${affected.number}`}
                    description={`${affected.customer} · Total del documento ${formatMoney(affected.total)}${type === '07' ? ` · Disponible para acreditar ${formatMoney(available)}` : ''}`}
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={billing.show(affected.id)}>Volver</Link>
                        </Button>
                    }
                />

                {blocked && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertDescription>{blocked}</AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardContent className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="note-reason">Motivo</Label>
                            <Select
                                value={reasonCode}
                                onValueChange={setReasonCode}
                            >
                                <SelectTrigger
                                    id="note-reason"
                                    className="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {reasons.map((r) => (
                                        <SelectItem
                                            key={r.value}
                                            value={r.value}
                                        >
                                            {r.value} · {r.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <p className="text-xs text-muted-foreground">
                                {mode === 'total'
                                    ? 'Se copia el documento completo.'
                                    : mode === 'items'
                                      ? 'Elige los ítems y ajusta cantidad o precio (sin superar el original).'
                                      : 'Registra los conceptos con su importe (incluye IGV).'}
                            </p>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="note-description">
                                Sustento (des_motivo)
                            </Label>
                            <Input
                                id="note-description"
                                value={reasonDescription}
                                maxLength={250}
                                placeholder={reason?.label}
                                onChange={(e) =>
                                    setReasonDescription(e.target.value)
                                }
                            />
                        </div>
                        {type === '07' && refundModes.length > 0 && (
                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="note-refund">
                                    Efecto en dinero
                                </Label>
                                <Select
                                    value={refundMode}
                                    onValueChange={setRefundMode}
                                >
                                    <SelectTrigger
                                        id="note-refund"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {refundModes.map((m) => (
                                            <SelectItem
                                                key={m.value}
                                                value={m.value}
                                            >
                                                {m.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-xs text-muted-foreground">
                                    Se aplica cuando SUNAT acepta la nota.
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Detalle</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {mode !== 'amount' && (
                            <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            {mode === 'items' && (
                                                <TableHead className="w-10" />
                                            )}
                                            <TableHead>Descripción</TableHead>
                                            <TableHead className="text-right">
                                                Vendido
                                            </TableHead>
                                            <TableHead className="w-32 text-right">
                                                Cantidad
                                            </TableHead>
                                            <TableHead className="w-36 text-right">
                                                P. unit. (con IGV)
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {affected.items.map((item) => {
                                            const line = itemLines[item.id];
                                            const left =
                                                Number(item.quantity) -
                                                Number(item.returned);

                                            return (
                                                <TableRow key={item.id}>
                                                    {mode === 'items' && (
                                                        <TableCell>
                                                            <Checkbox
                                                                aria-label={`Incluir ${item.description}`}
                                                                checked={
                                                                    line.include
                                                                }
                                                                disabled={
                                                                    isReturn &&
                                                                    left <= 0
                                                                }
                                                                onCheckedChange={(
                                                                    v,
                                                                ) =>
                                                                    setItemLines(
                                                                        (
                                                                            c,
                                                                        ) => ({
                                                                            ...c,
                                                                            [item.id]:
                                                                                {
                                                                                    ...c[
                                                                                        item
                                                                                            .id
                                                                                    ],
                                                                                    include:
                                                                                        v ===
                                                                                        true,
                                                                                },
                                                                        }),
                                                                    )
                                                                }
                                                            />
                                                        </TableCell>
                                                    )}
                                                    <TableCell>
                                                        {mode === 'items' &&
                                                        reasonCode === '03' ? (
                                                            <Input
                                                                aria-label="Descripción corregida"
                                                                value={
                                                                    line.description
                                                                }
                                                                onChange={(e) =>
                                                                    setItemLines(
                                                                        (
                                                                            c,
                                                                        ) => ({
                                                                            ...c,
                                                                            [item.id]:
                                                                                {
                                                                                    ...c[
                                                                                        item
                                                                                            .id
                                                                                    ],
                                                                                    description:
                                                                                        e
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                        }),
                                                                    )
                                                                }
                                                            />
                                                        ) : (
                                                            item.description
                                                        )}
                                                        {Number(item.returned) >
                                                            0 && (
                                                            <div className="text-xs text-muted-foreground">
                                                                Ya devuelto:{' '}
                                                                {formatQuantity(
                                                                    item.returned,
                                                                )}
                                                            </div>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-right tabular-nums">
                                                        {formatQuantity(
                                                            item.quantity,
                                                        )}{' '}
                                                        {item.unit}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {mode === 'total' ? (
                                                            formatQuantity(
                                                                item.quantity,
                                                            )
                                                        ) : (
                                                            <Input
                                                                aria-label={`Cantidad de ${item.description}`}
                                                                inputMode="decimal"
                                                                value={
                                                                    line.quantity
                                                                }
                                                                disabled={
                                                                    !line.include
                                                                }
                                                                className="h-8 text-right tabular-nums"
                                                                onChange={(e) =>
                                                                    setItemLines(
                                                                        (
                                                                            c,
                                                                        ) => ({
                                                                            ...c,
                                                                            [item.id]:
                                                                                {
                                                                                    ...c[
                                                                                        item
                                                                                            .id
                                                                                    ],
                                                                                    quantity:
                                                                                        e
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                        }),
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {mode === 'total' ? (
                                                            <Money
                                                                amount={
                                                                    item.unit_price
                                                                }
                                                            />
                                                        ) : (
                                                            <Input
                                                                aria-label={`Precio de ${item.description}`}
                                                                inputMode="decimal"
                                                                value={
                                                                    line.unit_price
                                                                }
                                                                disabled={
                                                                    !line.include
                                                                }
                                                                className="h-8 text-right tabular-nums"
                                                                onChange={(e) =>
                                                                    setItemLines(
                                                                        (
                                                                            c,
                                                                        ) => ({
                                                                            ...c,
                                                                            [item.id]:
                                                                                {
                                                                                    ...c[
                                                                                        item
                                                                                            .id
                                                                                    ],
                                                                                    unit_price:
                                                                                        e
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                        }),
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            </div>
                        )}

                        {mode === 'amount' && (
                            <div className="space-y-2">
                                {freeLines.map((line) => (
                                    <div
                                        key={line.key}
                                        className="grid gap-2 sm:grid-cols-[1fr_6rem_8rem_12rem_auto] sm:items-center"
                                    >
                                        <Input
                                            aria-label="Descripción"
                                            placeholder="Descripción (p. ej. Descuento por volumen)"
                                            value={line.description}
                                            onChange={(e) =>
                                                setFreeLines((ls) =>
                                                    ls.map((l) =>
                                                        l.key === line.key
                                                            ? {
                                                                  ...l,
                                                                  description:
                                                                      e.target
                                                                          .value,
                                                              }
                                                            : l,
                                                    ),
                                                )
                                            }
                                        />
                                        <Input
                                            aria-label="Cantidad"
                                            inputMode="decimal"
                                            value={line.quantity}
                                            className="text-right tabular-nums"
                                            onChange={(e) =>
                                                setFreeLines((ls) =>
                                                    ls.map((l) =>
                                                        l.key === line.key
                                                            ? {
                                                                  ...l,
                                                                  quantity:
                                                                      e.target
                                                                          .value,
                                                              }
                                                            : l,
                                                    ),
                                                )
                                            }
                                        />
                                        <Input
                                            aria-label="Importe unitario con IGV"
                                            inputMode="decimal"
                                            placeholder="0.00"
                                            value={line.unit_price}
                                            className="text-right tabular-nums"
                                            onChange={(e) =>
                                                setFreeLines((ls) =>
                                                    ls.map((l) =>
                                                        l.key === line.key
                                                            ? {
                                                                  ...l,
                                                                  unit_price:
                                                                      e.target
                                                                          .value,
                                                              }
                                                            : l,
                                                    ),
                                                )
                                            }
                                        />
                                        <Select
                                            value={line.affectation}
                                            onValueChange={(v) =>
                                                setFreeLines((ls) =>
                                                    ls.map((l) =>
                                                        l.key === line.key
                                                            ? {
                                                                  ...l,
                                                                  affectation:
                                                                      v as Affectation,
                                                              }
                                                            : l,
                                                    ),
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                aria-label="Afectación"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {affectations.map((a) => (
                                                    <SelectItem
                                                        key={a.value}
                                                        value={a.value}
                                                    >
                                                        {a.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Quitar línea"
                                            disabled={freeLines.length === 1}
                                            onClick={() =>
                                                setFreeLines((ls) =>
                                                    ls.filter(
                                                        (l) =>
                                                            l.key !== line.key,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                ))}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setFreeLines((ls) => [
                                            ...ls,
                                            {
                                                key: freeKey++,
                                                description: '',
                                                quantity: '1',
                                                unit_price: '',
                                                affectation: defaultAffectation,
                                            },
                                        ])
                                    }
                                >
                                    <Plus /> Agregar línea
                                </Button>
                            </div>
                        )}

                        <InputError message={firstError} />
                    </CardContent>
                </Card>

                <div className="flex flex-col gap-3 rounded-xl bg-card p-4 shadow-soft sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="text-sm text-muted-foreground">
                            Total de la nota
                        </div>
                        <Money
                            amount={preview}
                            className="text-2xl font-semibold"
                        />
                        {exceeds && (
                            <p className="text-sm text-destructive">
                                Supera lo disponible para acreditar (
                                {formatMoney(available)}).
                            </p>
                        )}
                    </div>
                    <Button
                        type="submit"
                        size="lg"
                        disabled={
                            processing ||
                            blocked !== null ||
                            exceeds ||
                            toScaled(preview, 2) <= 0n
                        }
                    >
                        {processing && (
                            <LoaderCircle className="animate-spin" />
                        )}
                        Emitir {typeLabel.toLowerCase()}
                    </Button>
                </div>
            </form>
        </>
    );
}

NoteCreate.layout = {
    breadcrumbs: [{ title: 'Comprobantes', href: billing.index() }],
};
