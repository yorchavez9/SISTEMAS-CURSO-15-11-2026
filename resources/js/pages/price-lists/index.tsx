import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Tags, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { EmptyState } from '@/components/shared/empty-state';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import priceListsRoutes from '@/routes/price-lists';
import type { PriceListRow } from '@/types';

function PriceListDialog({
    open,
    onOpenChange,
    priceList,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    priceList: PriceListRow | null;
}) {
    const form = useForm({
        name: priceList?.name ?? '',
        is_active: priceList?.is_active ?? true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (priceList) {
            form.put(priceListsRoutes.update.url(priceList.id), options);
        } else {
            form.post(priceListsRoutes.store.url(), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {priceList
                                ? 'Editar lista de precios'
                                : 'Nueva lista de precios'}
                        </DialogTitle>
                        <DialogDescription>
                            Los precios de cada producto en esta lista se
                            definen desde el producto.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="price-list-name">Nombre</Label>
                        <Input
                            id="price-list-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            placeholder="Mayorista"
                            autoFocus
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked === true)
                            }
                        />
                        Activa
                    </label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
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

export default function PriceListsIndex({
    priceLists,
}: {
    priceLists: PriceListRow[];
}) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<PriceListRow | null>(null);
    const [toDelete, setToDelete] = useState<PriceListRow | null>(null);

    const openDialog = (priceList: PriceListRow | null) => {
        setEditing(priceList);
        setOpen(true);
    };

    return (
        <>
            <Head title="Listas de precios" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Listas de precios"
                    description="Precios alternativos al precio de venta base (por ejemplo, mayorista). Se asignan a clientes."
                    actions={
                        <Can permission="products.prices">
                            <Button onClick={() => openDialog(null)}>
                                <Plus /> Nueva lista
                            </Button>
                        </Can>
                    }
                />
                {priceLists.length === 0 ? (
                    <EmptyState
                        icon={Tags}
                        title="No hay listas de precios"
                        description="Todos los clientes usan el precio de venta del producto."
                    />
                ) : (
                    <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Lista</TableHead>
                                    <TableHead className="text-right">
                                        Productos con precio
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Clientes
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
                                {priceLists.map((list) => (
                                    <TableRow key={list.id}>
                                        <TableCell className="font-medium">
                                            {list.name}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {list.products_count}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {list.customers_count}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    list.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {list.is_active
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell>
                                            <Can permission="products.prices">
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() =>
                                                            openDialog(list)
                                                        }
                                                        aria-label={`Editar ${list.name}`}
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() =>
                                                            setToDelete(list)
                                                        }
                                                        aria-label={`Eliminar ${list.name}`}
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </div>
                                            </Can>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
            <PriceListDialog
                key={`${editing?.id ?? 'new'}-${open}`}
                open={open}
                onOpenChange={setOpen}
                priceList={editing}
            />
            <AlertDialog
                open={toDelete !== null}
                onOpenChange={(value) => !value && setToDelete(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            ¿Eliminar la lista «{toDelete?.name}»?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Se quitarán sus {toDelete?.products_count ?? 0}{' '}
                            precios y sus {toDelete?.customers_count ?? 0}{' '}
                            clientes volverán al precio de venta base.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancelar</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-white hover:bg-destructive/90"
                            onClick={() =>
                                toDelete &&
                                router.delete(
                                    priceListsRoutes.destroy.url(toDelete.id),
                                    {
                                        preserveScroll: true,
                                        onFinish: () => setToDelete(null),
                                    },
                                )
                            }
                        >
                            Eliminar
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

PriceListsIndex.layout = {
    breadcrumbs: [
        { title: 'Listas de precios', href: priceListsRoutes.index() },
    ],
};
