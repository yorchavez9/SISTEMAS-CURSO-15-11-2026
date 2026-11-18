import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { StatusBadge } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import configuration from '@/routes/configuration';

type MethodRow = {
    id: number;
    name: string;
    kind: string;
    kind_label: string;
    affects_cash: boolean;
    requires_reference: boolean;
    is_active: boolean;
    sort: number;
    in_use: boolean;
};

type KindOption = { value: string; label: string };

export default function PaymentMethodsPage({
    methods,
    kinds,
    canEdit,
}: {
    methods: MethodRow[];
    kinds: KindOption[];
    canEdit: boolean;
}) {
    const [editing, setEditing] = useState<{ method: MethodRow | null } | null>(
        null,
    );

    return (
        <>
            <Head title="Medios de pago" />
            <div className="space-y-4">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-sm text-muted-foreground">
                        Los medios activos aparecen en el cobro del POS. Los que
                        «suman a caja» cuentan en el efectivo esperado del
                        cierre.
                    </p>
                    {canEdit && (
                        <Button onClick={() => setEditing({ method: null })}>
                            <Plus /> Nuevo medio de pago
                        </Button>
                    )}
                </div>
                <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-16">Orden</TableHead>
                                <TableHead>Nombre</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead>Reglas</TableHead>
                                <TableHead>Estado</TableHead>
                                {canEdit && <TableHead className="w-24" />}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {methods.map((m) => (
                                <TableRow key={m.id}>
                                    <TableCell className="text-muted-foreground tabular-nums">
                                        {m.sort}
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        {m.name}
                                    </TableCell>
                                    <TableCell>{m.kind_label}</TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {[
                                            m.affects_cash && 'Suma a caja',
                                            m.requires_reference &&
                                                'Pide referencia',
                                        ]
                                            .filter(Boolean)
                                            .join(' · ') || '—'}
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            tone={
                                                m.is_active
                                                    ? 'success'
                                                    : 'neutral'
                                            }
                                        >
                                            {m.is_active
                                                ? 'Activo'
                                                : 'Inactivo'}
                                        </StatusBadge>
                                    </TableCell>
                                    {canEdit && (
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar ${m.name}`}
                                                onClick={() =>
                                                    setEditing({ method: m })
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Eliminar ${m.name}`}
                                                disabled={m.in_use}
                                                title={
                                                    m.in_use
                                                        ? 'Tiene pagos: desactívalo en lugar de eliminarlo.'
                                                        : undefined
                                                }
                                                onClick={() =>
                                                    router.delete(
                                                        configuration.paymentMethods.destroy.url(
                                                            m.id,
                                                        ),
                                                        {
                                                            preserveScroll: true,
                                                            onError: (e) =>
                                                                toast.error(
                                                                    Object.values(
                                                                        e,
                                                                    )[0] ??
                                                                        'No se pudo eliminar.',
                                                                ),
                                                        },
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>
            {editing && (
                <MethodDialog
                    method={editing.method}
                    kinds={kinds}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function MethodDialog({
    method,
    kinds,
    onClose,
}: {
    method: MethodRow | null;
    kinds: KindOption[];
    onClose: () => void;
}) {
    const form = useForm({
        name: method?.name ?? '',
        kind: method?.kind ?? 'tarjeta',
        affects_cash: method?.affects_cash ?? false,
        requires_reference: method?.requires_reference ?? false,
        is_active: method?.is_active ?? true,
        sort: method ? String(method.sort) : '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (method) {
            form.put(
                configuration.paymentMethods.update.url(method.id),
                options,
            );
        } else {
            form.post(configuration.paymentMethods.store.url(), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {method
                                ? 'Editar medio de pago'
                                : 'Nuevo medio de pago'}
                        </DialogTitle>
                        <DialogDescription>
                            Solo el tipo «Efectivo» admite vuelto.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-[1fr_6rem]">
                        <div className="grid gap-2">
                            <Label htmlFor="pm-name">Nombre</Label>
                            <Input
                                id="pm-name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                required
                                autoFocus
                            />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="pm-sort">Orden</Label>
                            <Input
                                id="pm-sort"
                                type="number"
                                min={0}
                                value={form.data.sort}
                                onChange={(e) =>
                                    form.setData('sort', e.target.value)
                                }
                            />
                            <InputError message={form.errors.sort} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="pm-kind">Tipo</Label>
                        <Select
                            value={form.data.kind}
                            onValueChange={(v) => {
                                form.setData('kind', v);

                                if (v === 'efectivo') {
                                    form.setData('affects_cash', true);
                                }
                            }}
                        >
                            <SelectTrigger id="pm-kind" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {kinds.map((k) => (
                                    <SelectItem key={k.value} value={k.value}>
                                        {k.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.kind} />
                    </div>
                    <div className="space-y-2">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.affects_cash}
                                onCheckedChange={(v) =>
                                    form.setData('affects_cash', v === true)
                                }
                            />
                            Suma al efectivo esperado de la caja
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.requires_reference}
                                onCheckedChange={(v) =>
                                    form.setData(
                                        'requires_reference',
                                        v === true,
                                    )
                                }
                            />
                            Exige n.º de operación o referencia
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_active}
                                onCheckedChange={(v) =>
                                    form.setData('is_active', v === true)
                                }
                            />
                            Activo
                        </label>
                        <InputError message={form.errors.is_active} />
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
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
