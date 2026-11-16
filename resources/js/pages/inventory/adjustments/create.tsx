import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { ProductPicker } from '@/components/inventory/product-picker';
import type { PickedProduct } from '@/components/inventory/product-picker';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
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
import { useCan } from '@/hooks/use-can';
import { formatQuantity } from '@/lib/quantity';
import inventory from '@/routes/inventory';
import type { AdjustmentKindOption, Option } from '@/types';

type Line = { product: PickedProduct; quantity: string; unit_cost: string };

type FormData = {
    warehouse_id: string;
    kind: string;
    reason: string;
    notes: string;
    approve_now: boolean;
    lines: Line[];
};

const kindHelp: Record<string, string> = {
    entrada: 'Suma stock. El costo unitario actualiza el costo promedio.',
    salida: 'Resta stock al costo promedio actual.',
    conteo: 'Escribe la cantidad contada: el sistema registra solo la diferencia con su stock.',
};

export default function AdjustmentCreate({
    warehouses,
    kinds,
}: {
    warehouses: Option[];
    kinds: AdjustmentKindOption[];
}) {
    const { can } = useCan();
    const form = useForm<FormData>({
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        kind: 'entrada',
        reason: 'inventario_inicial',
        notes: '',
        approve_now: can('inventory.approve'),
        lines: [],
    });
    const errors = form.errors as Record<string, string>;
    const kind = kinds.find((k) => k.value === form.data.kind);
    const withCost = form.data.kind !== 'salida';

    const setKind = (value: string) => {
        const next = kinds.find((k) => k.value === value);
        form.setData((data) => ({
            ...data,
            kind: value,
            reason: next?.reasons[0]?.value ?? '',
        }));
    };

    const setLine = (index: number, changes: Partial<Line>) =>
        form.setData(
            'lines',
            form.data.lines.map((line, i) =>
                i === index ? { ...line, ...changes } : line,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(({ lines, ...data }) => ({
            ...data,
            items: lines.map((line) => ({
                product_id: line.product.id,
                quantity: line.quantity,
                unit_cost:
                    withCost && line.unit_cost !== '' ? line.unit_cost : null,
            })),
        }));
        form.post(inventory.adjustments.store.url());
    };

    return (
        <>
            <Head title="Nuevo ajuste" />
            <form
                onSubmit={submit}
                className="flex flex-1 flex-col gap-6 p-4 md:p-6"
            >
                <PageHeader
                    title="Nuevo ajuste de inventario"
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={inventory.adjustments.index()}>
                                    Cancelar
                                </Link>
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    form.data.lines.length === 0
                                }
                            >
                                {form.processing && (
                                    <LoaderCircle className="size-4 animate-spin" />
                                )}
                                {form.data.approve_now
                                    ? 'Registrar y aplicar'
                                    : 'Guardar borrador'}
                            </Button>
                        </>
                    }
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Datos del ajuste</CardTitle>
                        <CardDescription>
                            {kindHelp[form.data.kind]}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-3">
                        <div className="grid gap-2 md:col-span-3">
                            <Label>Tipo</Label>
                            <RadioGroup
                                value={form.data.kind}
                                onValueChange={setKind}
                                className="flex flex-wrap gap-6"
                            >
                                {kinds.map((k) => (
                                    <label
                                        key={k.value}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <RadioGroupItem value={k.value} />{' '}
                                        {k.label}
                                    </label>
                                ))}
                            </RadioGroup>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="warehouse_id">Almacén</Label>
                            <Select
                                value={form.data.warehouse_id}
                                onValueChange={(v) =>
                                    form.setData('warehouse_id', v)
                                }
                            >
                                <SelectTrigger
                                    id="warehouse_id"
                                    className="w-full"
                                >
                                    <SelectValue placeholder="Elige un almacén" />
                                </SelectTrigger>
                                <SelectContent>
                                    {warehouses.map((w) => (
                                        <SelectItem
                                            key={w.id}
                                            value={String(w.id)}
                                        >
                                            {w.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.warehouse_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="reason">Motivo</Label>
                            <Select
                                value={form.data.reason}
                                onValueChange={(v) => form.setData('reason', v)}
                            >
                                <SelectTrigger id="reason" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {kind?.reasons.map((r) => (
                                        <SelectItem
                                            key={r.value}
                                            value={r.value}
                                        >
                                            {r.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.reason} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="notes">Observaciones</Label>
                            <Textarea
                                id="notes"
                                rows={1}
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>Productos</CardTitle>
                            <CardDescription>
                                Solo productos que controlan stock.
                            </CardDescription>
                        </div>
                        <ProductPicker
                            warehouseId={
                                form.data.warehouse_id
                                    ? Number(form.data.warehouse_id)
                                    : null
                            }
                            exclude={form.data.lines.map((l) => l.product.id)}
                            onPick={(product) =>
                                form.setData('lines', [
                                    ...form.data.lines,
                                    {
                                        product,
                                        quantity:
                                            form.data.kind === 'conteo'
                                                ? '0'
                                                : '1',
                                        unit_cost: '',
                                    },
                                ])
                            }
                        />
                    </CardHeader>
                    <CardContent>
                        {form.data.lines.length === 0 ? (
                            <p className="py-6 text-center text-sm text-muted-foreground">
                                Agrega productos con el buscador o el lector de
                                código de barras.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Producto</TableHead>
                                        <TableHead className="text-right">
                                            Stock actual
                                        </TableHead>
                                        <TableHead className="w-36">
                                            {form.data.kind === 'conteo'
                                                ? 'Cantidad contada'
                                                : 'Cantidad'}
                                        </TableHead>
                                        {withCost && (
                                            <TableHead className="w-36">
                                                Costo unit.{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    (opc.)
                                                </span>
                                            </TableHead>
                                        )}
                                        <TableHead className="w-10" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {form.data.lines.map((line, index) => (
                                        <TableRow key={line.product.id}>
                                            <TableCell>
                                                <div className="font-medium">
                                                    {line.product.name}
                                                </div>
                                                <div className="font-mono text-xs text-muted-foreground">
                                                    {line.product.code} ·{' '}
                                                    {line.product.unit}
                                                </div>
                                                <InputError
                                                    message={
                                                        errors[
                                                            `items.${index}.product_id`
                                                        ] ??
                                                        errors[
                                                            `items.${index}.quantity`
                                                        ] ??
                                                        errors[
                                                            `items.${index}.unit_cost`
                                                        ]
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell className="text-right text-muted-foreground tabular-nums">
                                                {formatQuantity(
                                                    line.product.stock ?? 0,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <Input
                                                    type="number"
                                                    step="any"
                                                    min={0}
                                                    value={line.quantity}
                                                    onChange={(e) =>
                                                        setLine(index, {
                                                            quantity:
                                                                e.target.value,
                                                        })
                                                    }
                                                    aria-label="Cantidad"
                                                    className="tabular-nums"
                                                />
                                            </TableCell>
                                            {withCost && (
                                                <TableCell>
                                                    <Input
                                                        type="number"
                                                        step="any"
                                                        min={0}
                                                        value={line.unit_cost}
                                                        onChange={(e) =>
                                                            setLine(index, {
                                                                unit_cost:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                        placeholder="Promedio"
                                                        aria-label="Costo unitario"
                                                        className="tabular-nums"
                                                    />
                                                </TableCell>
                                            )}
                                            <TableCell>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        form.setData(
                                                            'lines',
                                                            form.data.lines.filter(
                                                                (_, i) =>
                                                                    i !== index,
                                                            ),
                                                        )
                                                    }
                                                    aria-label="Quitar"
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                        <InputError message={errors.items} className="mt-3" />
                    </CardContent>
                </Card>

                {can('inventory.approve') && (
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.approve_now}
                            onCheckedChange={(v) =>
                                form.setData('approve_now', v === true)
                            }
                        />
                        Aplicar al stock ahora (aprobar). Si lo desmarcas, queda
                        como borrador para revisión.
                    </label>
                )}
            </form>
        </>
    );
}

AdjustmentCreate.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Ajustes', href: inventory.adjustments.index() },
    ],
};
