import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, MoreHorizontal, Plus, Store } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { EmptyState } from '@/components/shared/empty-state';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import configuration from '@/routes/configuration';
import type { EstablishmentRow } from '@/types';

function EstablishmentDialog({
    open,
    onOpenChange,
    establishment,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    establishment: EstablishmentRow | null;
}) {
    const editing = establishment !== null;
    const form = useForm({
        cod_local: establishment?.cod_local ?? '',
        name: establishment?.name ?? '',
        address: establishment?.address ?? '',
        ubigeo: establishment?.ubigeo ?? '',
        is_main: establishment?.is_main ?? false,
        phone: establishment?.phone ?? '',
        email: establishment?.email ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (establishment) {
            form.transform(({ cod_local: _ignored, ...data }) => data);
            form.put(
                configuration.establishments.update.url(establishment.id),
                options,
            );
        } else {
            form.transform((data) => data);
            form.post(configuration.establishments.store.url(), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {editing
                                ? `Editar ${establishment.name}`
                                : 'Nueva sucursal'}
                        </DialogTitle>
                        <DialogDescription>
                            Se registra en la API SUNAT y luego en el sistema.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="cod_local">Código</Label>
                            <Input
                                id="cod_local"
                                value={form.data.cod_local}
                                onChange={(e) =>
                                    form.setData('cod_local', e.target.value)
                                }
                                inputMode="numeric"
                                maxLength={4}
                                placeholder="0001"
                                disabled={editing}
                                required
                                className="tabular-nums"
                            />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="name">Nombre</Label>
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                required
                            />
                        </div>
                    </div>
                    <InputError message={form.errors.cod_local} />
                    <InputError message={form.errors.name} />
                    <p className="text-xs text-muted-foreground">
                        Código de establecimiento SUNAT de 4 dígitos. «0000» es
                        el domicilio fiscal.
                    </p>
                    <div className="grid gap-2">
                        <Label htmlFor="address">Dirección</Label>
                        <Input
                            id="address"
                            value={form.data.address}
                            onChange={(e) =>
                                form.setData('address', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.address} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="ubigeo">Ubigeo</Label>
                            <Input
                                id="ubigeo"
                                value={form.data.ubigeo}
                                onChange={(e) =>
                                    form.setData('ubigeo', e.target.value)
                                }
                                inputMode="numeric"
                                maxLength={6}
                                placeholder="150101"
                                required
                                className="tabular-nums"
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="phone">Teléfono</Label>
                            <Input
                                id="phone"
                                value={form.data.phone}
                                onChange={(e) =>
                                    form.setData('phone', e.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Correo</Label>
                            <Input
                                id="email"
                                type="email"
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                            />
                        </div>
                    </div>
                    <InputError message={form.errors.ubigeo} />
                    <InputError message={form.errors.email} />
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_main}
                            onCheckedChange={(checked) =>
                                form.setData('is_main', checked === true)
                            }
                        />
                        Es el establecimiento principal (domicilio fiscal)
                    </label>
                    <InputError
                        message={(form.errors as Record<string, string>).api}
                    />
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
                            {editing ? 'Guardar cambios' : 'Registrar sucursal'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function EstablishmentsPage({
    establishments,
}: {
    establishments: EstablishmentRow[];
}) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<EstablishmentRow | null>(null);
    const [toDelete, setToDelete] = useState<EstablishmentRow | null>(null);

    const open = (establishment: EstablishmentRow | null) => {
        setEditing(establishment);
        setDialogOpen(true);
    };

    return (
        <>
            <Head title="Sucursales" />
            <div className="space-y-4">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <p className="text-sm text-muted-foreground">
                        Las sucursales se crean y editan en la API. Para traer
                        las que ya existen en la API usa la pestaña
                        Sincronización.
                    </p>
                    <Can permission="settings.company.manage">
                        <Button onClick={() => open(null)}>
                            <Plus />
                            Nueva sucursal
                        </Button>
                    </Can>
                </div>

                {establishments.length === 0 ? (
                    <EmptyState
                        icon={Store}
                        title="No hay sucursales"
                        description="Sincroniza las sucursales de la API o registra una nueva."
                    />
                ) : (
                    <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Código</TableHead>
                                    <TableHead>Sucursal</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Ubigeo
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="text-right">
                                        Series
                                    </TableHead>
                                    <TableHead>
                                        <span className="sr-only">
                                            Acciones
                                        </span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {establishments.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell className="font-mono">
                                            {e.cod_local}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap items-center gap-2 font-medium">
                                                {e.name}
                                                {e.is_default && (
                                                    <Badge>
                                                        Predeterminada
                                                    </Badge>
                                                )}
                                                {e.is_main && (
                                                    <Badge variant="secondary">
                                                        Principal
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {e.address}
                                            </div>
                                        </TableCell>
                                        <TableCell className="hidden tabular-nums md:table-cell">
                                            {e.ubigeo ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-1">
                                                <StatusBadge
                                                    tone={
                                                        e.is_active
                                                            ? 'success'
                                                            : 'neutral'
                                                    }
                                                >
                                                    {e.is_active
                                                        ? 'Activa'
                                                        : 'Inactiva'}
                                                </StatusBadge>
                                                <StatusBadge
                                                    tone={
                                                        e.api_id
                                                            ? 'info'
                                                            : 'warning'
                                                    }
                                                >
                                                    {e.api_id
                                                        ? 'En la API'
                                                        : 'Solo local'}
                                                </StatusBadge>
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {e.series_count}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Can permission="settings.company.manage">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Acciones de ${e.name}`}
                                                        >
                                                            <MoreHorizontal />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem
                                                            onSelect={() =>
                                                                open(e)
                                                            }
                                                        >
                                                            Editar
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            disabled={
                                                                e.is_default ||
                                                                !e.is_active
                                                            }
                                                            onSelect={() =>
                                                                router.post(
                                                                    configuration.establishments.default.url(
                                                                        e.id,
                                                                    ),
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            Marcar como
                                                            predeterminada
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            variant="destructive"
                                                            disabled={
                                                                e.is_default ||
                                                                e.series_count >
                                                                    0
                                                            }
                                                            onSelect={() =>
                                                                setToDelete(e)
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

            <EstablishmentDialog
                key={editing?.id ?? 'new'}
                open={dialogOpen}
                onOpenChange={setDialogOpen}
                establishment={editing}
            />

            <AlertDialog
                open={toDelete !== null}
                onOpenChange={(value) => !value && setToDelete(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            ¿Eliminar la sucursal «{toDelete?.name}»?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Se eliminará también en la API SUNAT. La API lo
                            impide si la sucursal tiene comprobantes.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancelar</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-white hover:bg-destructive/90"
                            onClick={() =>
                                toDelete &&
                                router.delete(
                                    configuration.establishments.destroy.url(
                                        toDelete.id,
                                    ),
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
