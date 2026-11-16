import { Head, Link, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { LoaderCircle, Settings2, Wallet } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    countTotal,
    DenominationCount,
} from '@/components/sales/denomination-count';
import { Can } from '@/components/shared/can';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import { DataTable } from '@/components/tables/data-table';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import { formatDateTime } from '@/lib/dates';
import cash from '@/routes/cash';
import type { CashSessionRow, ListQuery, Option, Paginated } from '@/types';

const ONLY = ['sessions', 'query'];

export default function CashIndex({
    current,
    registers,
    denominations,
    sessions,
    query,
    can,
}: {
    current: {
        id: number;
        code: string;
        register: string | null;
        opened_at: string;
        expected_cash: string;
    } | null;
    registers: Option[];
    denominations: string[];
    sessions: Paginated<CashSessionRow>;
    query: ListQuery;
    can: { open: boolean };
}) {
    const [opening, setOpening] = useState(false);

    const columns: ColumnDef<CashSessionRow>[] = [
        {
            accessorKey: 'code',
            header: 'Turno',
            cell: ({ row }) => (
                <Link
                    href={cash.sessions.show(row.original.id)}
                    className="font-mono font-medium hover:underline"
                >
                    {row.original.code}
                </Link>
            ),
        },
        { accessorKey: 'register', header: 'Caja' },
        { accessorKey: 'opener', header: 'Cajero' },
        {
            id: 'period',
            header: 'Apertura / cierre',
            cell: ({ row }) => (
                <div className="text-sm tabular-nums">
                    <div>{formatDateTime(row.original.opened_at)}</div>
                    <div className="text-xs text-muted-foreground">
                        {formatDateTime(row.original.closed_at)}
                    </div>
                </div>
            ),
        },
        {
            id: 'opening',
            header: () => <div className="text-right">Inicial</div>,
            cell: ({ row }) => (
                <div className="text-right">
                    <Money amount={row.original.opening_amount} />
                </div>
            ),
        },
        {
            id: 'difference',
            header: () => <div className="text-right">Diferencia</div>,
            cell: ({ row }) =>
                row.original.difference === null ? (
                    <div className="text-right text-muted-foreground">—</div>
                ) : (
                    <div
                        className={
                            Number(row.original.difference) === 0
                                ? 'text-right'
                                : 'text-right text-destructive'
                        }
                    >
                        <Money amount={row.original.difference} />
                    </div>
                ),
        },
        {
            id: 'status',
            header: 'Estado',
            cell: ({ row }) => (
                <StatusBadge
                    tone={
                        row.original.status === 'abierta'
                            ? 'success'
                            : 'neutral'
                    }
                >
                    {row.original.status === 'abierta' ? 'Abierta' : 'Cerrada'}
                </StatusBadge>
            ),
        },
    ];

    return (
        <>
            <Head title="Caja" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Caja"
                    description="Turnos de caja: apertura, movimientos y cierre con arqueo."
                    actions={
                        <Can permission="settings.company.manage">
                            <Button variant="outline" asChild>
                                <Link href={cash.registers.index()}>
                                    <Settings2 /> Cajas
                                </Link>
                            </Button>
                        </Can>
                    }
                />

                {current ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Wallet className="size-4" /> Tu turno{' '}
                                {current.code} está abierto
                            </CardTitle>
                            <CardDescription>
                                {current.register} · desde{' '}
                                {formatDateTime(current.opened_at)}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <div className="text-sm text-muted-foreground">
                                    Efectivo esperado
                                </div>
                                <Money
                                    amount={current.expected_cash}
                                    className="text-2xl font-semibold"
                                />
                            </div>
                            <Button asChild>
                                <Link href={cash.sessions.show(current.id)}>
                                    Ver turno y cerrar
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    can.open && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    No tienes un turno abierto
                                </CardTitle>
                                <CardDescription>
                                    Abre tu caja para cobrar en el punto de
                                    venta.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Button
                                    onClick={() => setOpening(true)}
                                    disabled={registers.length === 0}
                                >
                                    <Wallet /> Abrir caja
                                </Button>
                                {registers.length === 0 && (
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        No hay cajas libres en tus sucursales.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    )
                )}

                <DataTable
                    columns={columns}
                    paginator={sessions}
                    query={query}
                    only={ONLY}
                    searchable={false}
                    emptyTitle="Sin turnos"
                    emptyDescription="Los turnos de caja aparecerán aquí."
                />
            </div>

            {opening && (
                <OpenDialog
                    registers={registers}
                    denominations={denominations}
                    onClose={() => setOpening(false)}
                />
            )}
        </>
    );
}

function OpenDialog({
    registers,
    denominations,
    onClose,
}: {
    registers: Option[];
    denominations: string[];
    onClose: () => void;
}) {
    const [detailed, setDetailed] = useState(false);
    const [counts, setCounts] = useState<Record<string, string>>({});
    const form = useForm({
        cash_register_id: registers[0] ? String(registers[0].id) : '',
        opening_amount: '',
        notes: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            opening_amount: detailed ? null : data.opening_amount || '0',
            counts: detailed ? counts : null,
        }));
        form.post(cash.open.url(), { onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Abrir caja</DialogTitle>
                        <DialogDescription>
                            Registra el efectivo con el que inicias el turno.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="open-register">Caja</Label>
                        <Select
                            value={form.data.cash_register_id}
                            onValueChange={(v) =>
                                form.setData('cash_register_id', v)
                            }
                        >
                            <SelectTrigger
                                id="open-register"
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {registers.map((r) => (
                                    <SelectItem key={r.id} value={String(r.id)}>
                                        {r.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.cash_register_id} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Switch
                            checked={detailed}
                            onCheckedChange={setDetailed}
                        />{' '}
                        Contar por denominación
                    </label>
                    {detailed ? (
                        <div className="space-y-2">
                            <DenominationCount
                                denominations={denominations}
                                counts={counts}
                                onChange={setCounts}
                            />
                            <p className="text-right text-sm">
                                Total:{' '}
                                <Money
                                    amount={countTotal(denominations, counts)}
                                    className="font-semibold"
                                />
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-2">
                            <Label htmlFor="open-amount">Monto inicial</Label>
                            <Input
                                id="open-amount"
                                inputMode="decimal"
                                placeholder="0.00"
                                value={form.data.opening_amount}
                                onChange={(e) =>
                                    form.setData(
                                        'opening_amount',
                                        e.target.value,
                                    )
                                }
                                className="text-right tabular-nums"
                                autoFocus
                            />
                            <InputError message={form.errors.opening_amount} />
                        </div>
                    )}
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
                            disabled={
                                form.processing || !form.data.cash_register_id
                            }
                        >
                            {form.processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Abrir turno
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

CashIndex.layout = {
    breadcrumbs: [{ title: 'Caja', href: cash.index() }],
};
