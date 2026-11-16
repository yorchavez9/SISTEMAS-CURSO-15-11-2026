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
import { formatQuantity } from '@/lib/quantity';
import inventory from '@/routes/inventory';
import type { Option } from '@/types';

type Line = { product: PickedProduct; quantity: string };

export default function TransferCreate({
    warehouses,
}: {
    warehouses: Option[];
}) {
    const form = useForm<{
        from_warehouse_id: string;
        to_warehouse_id: string;
        notes: string;
        send_now: boolean;
        lines: Line[];
    }>({
        from_warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        to_warehouse_id: warehouses[1] ? String(warehouses[1].id) : '',
        notes: '',
        send_now: true,
        lines: [],
    });
    const errors = form.errors as Record<string, string>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(({ lines, ...data }) => ({
            ...data,
            items: lines.map((line) => ({
                product_id: line.product.id,
                quantity: line.quantity,
            })),
        }));
        form.post(inventory.transfers.store.url());
    };

    return (
        <>
            <Head title="Nueva transferencia" />
            <form
                onSubmit={submit}
                className="flex flex-1 flex-col gap-6 p-4 md:p-6"
            >
                <PageHeader
                    title="Nueva transferencia"
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={inventory.transfers.index()}>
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
                                {form.data.send_now
                                    ? 'Registrar y enviar'
                                    : 'Guardar borrador'}
                            </Button>
                        </>
                    }
                />
                {warehouses.length < 2 && (
                    <p className="text-sm text-muted-foreground">
                        Necesitas al menos dos almacenes activos para
                        transferir.
                    </p>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Almacenes</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="from">Origen</Label>
                            <Select
                                value={form.data.from_warehouse_id}
                                onValueChange={(v) =>
                                    form.setData((d) => ({
                                        ...d,
                                        from_warehouse_id: v,
                                        lines: [],
                                    }))
                                }
                            >
                                <SelectTrigger id="from" className="w-full">
                                    <SelectValue placeholder="Origen" />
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
                            <InputError
                                message={form.errors.from_warehouse_id}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="to">Destino</Label>
                            <Select
                                value={form.data.to_warehouse_id}
                                onValueChange={(v) =>
                                    form.setData('to_warehouse_id', v)
                                }
                            >
                                <SelectTrigger id="to" className="w-full">
                                    <SelectValue placeholder="Destino" />
                                </SelectTrigger>
                                <SelectContent>
                                    {warehouses
                                        .filter(
                                            (w) =>
                                                String(w.id) !==
                                                form.data.from_warehouse_id,
                                        )
                                        .map((w) => (
                                            <SelectItem
                                                key={w.id}
                                                value={String(w.id)}
                                            >
                                                {w.label}
                                            </SelectItem>
                                        ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.to_warehouse_id} />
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
                                Se muestra el stock disponible en el almacén de
                                origen.
                            </CardDescription>
                        </div>
                        <ProductPicker
                            warehouseId={
                                form.data.from_warehouse_id
                                    ? Number(form.data.from_warehouse_id)
                                    : null
                            }
                            exclude={form.data.lines.map((l) => l.product.id)}
                            onPick={(product) =>
                                form.setData('lines', [
                                    ...form.data.lines,
                                    { product, quantity: '1' },
                                ])
                            }
                        />
                    </CardHeader>
                    <CardContent>
                        {form.data.lines.length === 0 ? (
                            <p className="py-6 text-center text-sm text-muted-foreground">
                                Agrega los productos a transferir.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Producto</TableHead>
                                        <TableHead className="text-right">
                                            Disponible
                                        </TableHead>
                                        <TableHead className="w-36">
                                            Cantidad
                                        </TableHead>
                                        <TableHead className="w-10" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {form.data.lines.map((line, index) => {
                                        const exceeds =
                                            Number(line.quantity) >
                                            Number(line.product.stock ?? 0);

                                        return (
                                            <TableRow key={line.product.id}>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {line.product.name}
                                                    </div>
                                                    <div className="font-mono text-xs text-muted-foreground">
                                                        {line.product.code}
                                                    </div>
                                                    <InputError
                                                        message={
                                                            errors[
                                                                `items.${index}.quantity`
                                                            ] ??
                                                            errors[
                                                                `items.${index}.product_id`
                                                            ]
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell className="text-right tabular-nums">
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
                                                            form.setData(
                                                                'lines',
                                                                form.data.lines.map(
                                                                    (l, i) =>
                                                                        i ===
                                                                        index
                                                                            ? {
                                                                                  ...l,
                                                                                  quantity:
                                                                                      e
                                                                                          .target
                                                                                          .value,
                                                                              }
                                                                            : l,
                                                                ),
                                                            )
                                                        }
                                                        aria-label="Cantidad"
                                                        aria-invalid={exceeds}
                                                        className="tabular-nums"
                                                    />
                                                </TableCell>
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
                                                                        i !==
                                                                        index,
                                                                ),
                                                            )
                                                        }
                                                        aria-label="Quitar"
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}
                        <InputError
                            message={errors.items ?? errors.transfer}
                            className="mt-3"
                        />
                    </CardContent>
                </Card>

                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.send_now}
                        onCheckedChange={(v) =>
                            form.setData('send_now', v === true)
                        }
                    />
                    Enviar ahora (descuenta el stock del origen). El destino
                    debe confirmar la recepción.
                </label>
            </form>
        </>
    );
}

TransferCreate.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Transferencias', href: inventory.transfers.index() },
    ],
};
