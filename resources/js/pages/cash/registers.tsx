import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Trash2, Wallet } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/shared/empty-state';
import { PageHeader } from '@/components/shared/page-header';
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
import cash from '@/routes/cash';
import type { CashRegisterRow, Option } from '@/types';

export default function CashRegisters({
    registers,
    establishments,
}: {
    registers: CashRegisterRow[];
    establishments: Option[];
}) {
    const [editing, setEditing] = useState<{
        register: CashRegisterRow | null;
    } | null>(null);

    return (
        <>
            <Head title="Cajas" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Cajas"
                    description="Cajas físicas por sucursal. Cada sucursal recibe una caja al registrarse o sincronizarse."
                    actions={
                        <Button
                            onClick={() => setEditing({ register: null })}
                            disabled={establishments.length === 0}
                        >
                            <Plus /> Nueva caja
                        </Button>
                    }
                />
                {registers.length === 0 ? (
                    <EmptyState
                        icon={Wallet}
                        title="No hay cajas"
                        description="Registra o sincroniza una sucursal: su caja se crea automáticamente."
                    />
                ) : (
                    <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nombre</TableHead>
                                    <TableHead>Sucursal</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="w-24" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {registers.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell className="font-medium">
                                            {r.name}
                                        </TableCell>
                                        <TableCell>{r.establishment}</TableCell>
                                        <TableCell>
                                            {r.open_by ? (
                                                <StatusBadge tone="success">
                                                    Abierta por {r.open_by}
                                                </StatusBadge>
                                            ) : (
                                                <StatusBadge
                                                    tone={
                                                        r.is_active
                                                            ? 'neutral'
                                                            : 'warning'
                                                    }
                                                >
                                                    {r.is_active
                                                        ? 'Libre'
                                                        : 'Inactiva'}
                                                </StatusBadge>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar ${r.name}`}
                                                onClick={() =>
                                                    setEditing({ register: r })
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Eliminar ${r.name}`}
                                                onClick={() =>
                                                    router.delete(
                                                        cash.registers.destroy.url(
                                                            r.id,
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
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
            {editing && (
                <RegisterDialog
                    register={editing.register}
                    establishments={establishments}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function RegisterDialog({
    register,
    establishments,
    onClose,
}: {
    register: CashRegisterRow | null;
    establishments: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        establishment_id: register
            ? String(register.establishment_id)
            : establishments[0]
              ? String(establishments[0].id)
              : '',
        name: register?.name ?? '',
        is_active: register?.is_active ?? true,
    });
    const errors = form.errors as Record<string, string>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (register) {
            form.put(cash.registers.update.url(register.id), options);
        } else {
            form.post(cash.registers.store.url(), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {register ? 'Editar caja' : 'Nueva caja'}
                        </DialogTitle>
                        <DialogDescription>
                            Cada caja pertenece a una sucursal.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="reg-establishment">Sucursal</Label>
                        <Select
                            value={form.data.establishment_id}
                            onValueChange={(v) =>
                                form.setData('establishment_id', v)
                            }
                        >
                            <SelectTrigger
                                id="reg-establishment"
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
                        <Label htmlFor="reg-name">Nombre</Label>
                        <Input
                            id="reg-name"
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
                        Activa
                    </label>
                    <InputError
                        message={form.errors.is_active ?? errors.register}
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
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

CashRegisters.layout = {
    breadcrumbs: [
        { title: 'Caja', href: cash.index() },
        { title: 'Cajas', href: cash.registers.index() },
    ],
};
