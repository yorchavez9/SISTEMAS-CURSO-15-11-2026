import { Head, router, useForm } from '@inertiajs/react';
import {
    LoaderCircle,
    MoreHorizontal,
    Plus,
    Warehouse as WarehouseIcon,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { EmptyState } from '@/components/shared/empty-state';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
import inventory from '@/routes/inventory';
import type { Option, WarehouseRow } from '@/types';

function WarehouseDialog({
    warehouse,
    establishments,
    onClose,
}: {
    warehouse: WarehouseRow | null;
    establishments: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        establishment_id: warehouse
            ? String(warehouse.establishment_id)
            : establishments[0]
              ? String(establishments[0].id)
              : '',
        name: warehouse?.name ?? '',
        is_active: warehouse?.is_active ?? true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (warehouse) {
            form.put(inventory.warehouses.update.url(warehouse.id), options);
        } else {
            form.post(inventory.warehouses.store.url(), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {warehouse ? 'Editar almacén' : 'Nuevo almacén'}
                        </DialogTitle>
                        <DialogDescription>
                            Cada almacén pertenece a una sucursal.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="wh-establishment">Sucursal</Label>
                        <Select
                            value={form.data.establishment_id}
                            onValueChange={(v) =>
                                form.setData('establishment_id', v)
                            }
                        >
                            <SelectTrigger
                                id="wh-establishment"
                                className="w-full"
                            >
                                <SelectValue placeholder="Elige la sucursal" />
                            </SelectTrigger>
                            <SelectContent>
                                {establishments.map((e) => (
                                    <SelectItem key={e.id} value={String(e.id)}>
                                        {e.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.establishment_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="wh-name">Nombre</Label>
                        <Input
                            id="wh-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                            autoFocus
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(v) =>
                                form.setData('is_active', v === true)
                            }
                        />{' '}
                        Activo
                    </label>
                    <InputError message={form.errors.is_active} />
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
                                <LoaderCircle className="size-4 animate-spin" />
                            )}
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function WarehousesPage({
    warehouses,
    establishments,
}: {
    warehouses: WarehouseRow[];
    establishments: Option[];
}) {
    const [dialog, setDialog] = useState<{
        warehouse: WarehouseRow | null;
    } | null>(null);

    return (
        <>
            <Head title="Almacenes" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Almacenes"
                    description="Cada sucursal tiene un almacén predeterminado, que usa su punto de venta. Se crea solo al registrar o sincronizar la sucursal."
                    actions={
                        <Can permission="inventory.warehouses">
                            <Button
                                onClick={() => setDialog({ warehouse: null })}
                                disabled={establishments.length === 0}
                            >
                                <Plus /> Nuevo almacén
                            </Button>
                        </Can>
                    }
                />
                {warehouses.length === 0 ? (
                    <EmptyState
                        icon={WarehouseIcon}
                        title="No hay almacenes"
                        description="Registra o sincroniza una sucursal en Configuración: su almacén se crea automáticamente."
                    />
                ) : (
                    <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Almacén</TableHead>
                                    <TableHead>Sucursal</TableHead>
                                    <TableHead className="text-right">
                                        Productos con stock
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Valorizado
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>
                                        <span className="sr-only">
                                            Acciones
                                        </span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {warehouses.map((w) => (
                                    <TableRow key={w.id}>
                                        <TableCell>
                                            <span className="flex items-center gap-2 font-medium">
                                                {w.name}
                                                {w.is_default && (
                                                    <Badge>
                                                        Predeterminado
                                                    </Badge>
                                                )}
                                            </span>
                                        </TableCell>
                                        <TableCell>{w.establishment}</TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {w.products}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Money amount={w.value} />
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    w.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {w.is_active
                                                    ? 'Activo'
                                                    : 'Inactivo'}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Can permission="inventory.warehouses">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Acciones de ${w.name}`}
                                                        >
                                                            <MoreHorizontal />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem
                                                            onSelect={() =>
                                                                setDialog({
                                                                    warehouse:
                                                                        w,
                                                                })
                                                            }
                                                        >
                                                            Editar
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            disabled={
                                                                w.is_default ||
                                                                !w.is_active
                                                            }
                                                            onSelect={() =>
                                                                router.post(
                                                                    inventory.warehouses.default.url(
                                                                        w.id,
                                                                    ),
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            Marcar como
                                                            predeterminado
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            variant="destructive"
                                                            disabled={
                                                                w.is_default ||
                                                                w.products > 0
                                                            }
                                                            onSelect={() =>
                                                                router.delete(
                                                                    inventory.warehouses.destroy.url(
                                                                        w.id,
                                                                    ),
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            Eliminar
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </Can>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
            {dialog && (
                <WarehouseDialog
                    warehouse={dialog.warehouse}
                    establishments={establishments}
                    onClose={() => setDialog(null)}
                />
            )}
        </>
    );
}

WarehousesPage.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Almacenes', href: inventory.warehouses.index() },
    ],
};
