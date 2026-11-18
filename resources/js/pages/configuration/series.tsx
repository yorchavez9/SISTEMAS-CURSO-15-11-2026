import { Head, router, useForm } from '@inertiajs/react';
import { Hash, LoaderCircle, MoreHorizontal, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { EmptyState } from '@/components/shared/empty-state';
import { StatusBadge } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import configuration from '@/routes/configuration';
import type { SeriesRow, SeriesTypeOption } from '@/types';

type Props = {
    series: SeriesRow[];
    establishments: { id: number; label: string; in_api: boolean }[];
    types: SeriesTypeOption[];
};

type Item = { document_type: string; series: string; initial_number: string };

function CreateSeriesDialog({
    open,
    onOpenChange,
    establishments,
    types,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    establishments: Props['establishments'];
    types: SeriesTypeOption[];
}) {
    const available = establishments.filter((e) => e.in_api);
    const form = useForm<{ establishment_id: string; items: Item[] }>({
        establishment_id: available[0] ? String(available[0].id) : '',
        items: [
            { document_type: 'factura', series: 'F001', initial_number: '0' },
        ],
    });
    const errors = form.errors as Record<string, string>;

    const setItem = (index: number, changes: Partial<Item>) =>
        form.setData(
            'items',
            form.data.items.map((item, i) =>
                i === index ? { ...item, ...changes } : item,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(configuration.series.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
                form.reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-2xl">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Nuevas series</DialogTitle>
                        <DialogDescription>
                            Se crean en la API SUNAT, que administra el
                            correlativo. Normalmente el correlativo inicial es
                            0.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="establishment_id">Sucursal</Label>
                        <Select
                            value={form.data.establishment_id}
                            onValueChange={(value) =>
                                form.setData('establishment_id', value)
                            }
                        >
                            <SelectTrigger id="establishment_id">
                                <SelectValue placeholder="Elige una sucursal registrada en la API" />
                            </SelectTrigger>
                            <SelectContent>
                                {available.map((e) => (
                                    <SelectItem key={e.id} value={String(e.id)}>
                                        {e.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.establishment_id} />
                    </div>

                    <div className="space-y-2">
                        {form.data.items.map((item, index) => (
                            <div
                                key={index}
                                className="grid grid-cols-[1fr_6rem_7rem_auto] items-start gap-2"
                            >
                                <div className="grid gap-1">
                                    <Select
                                        value={item.document_type}
                                        onValueChange={(value) =>
                                            setItem(index, {
                                                document_type: value,
                                                series:
                                                    types.find(
                                                        (t) =>
                                                            t.value === value,
                                                    )?.example ?? '',
                                            })
                                        }
                                    >
                                        <SelectTrigger
                                            aria-label="Tipo de comprobante"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {types.map((type) => (
                                                <SelectItem
                                                    key={type.value}
                                                    value={type.value}
                                                >
                                                    {type.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="grid gap-1">
                                    <Input
                                        aria-label="Serie"
                                        value={item.series}
                                        maxLength={4}
                                        onChange={(e) =>
                                            setItem(index, {
                                                series: e.target.value.toUpperCase(),
                                            })
                                        }
                                        className="font-mono uppercase"
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Input
                                        aria-label="Correlativo inicial"
                                        type="number"
                                        min={0}
                                        value={item.initial_number}
                                        onChange={(e) =>
                                            setItem(index, {
                                                initial_number: e.target.value,
                                            })
                                        }
                                        className="tabular-nums"
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    disabled={form.data.items.length === 1}
                                    onClick={() =>
                                        form.setData(
                                            'items',
                                            form.data.items.filter(
                                                (_, i) => i !== index,
                                            ),
                                        )
                                    }
                                    aria-label="Quitar fila"
                                >
                                    <Trash2 />
                                </Button>
                                <div className="col-span-4">
                                    <InputError
                                        message={
                                            errors[`items.${index}.series`] ??
                                            errors[
                                                `items.${index}.document_type`
                                            ]
                                        }
                                    />
                                </div>
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={form.data.items.length >= 10}
                            onClick={() =>
                                form.setData('items', [
                                    ...form.data.items,
                                    {
                                        document_type: 'boleta',
                                        series: 'B001',
                                        initial_number: '0',
                                    },
                                ])
                            }
                        >
                            <Plus />
                            Agregar serie
                        </Button>
                    </div>
                    <InputError message={errors.items ?? errors.series} />

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing || available.length === 0}
                        >
                            {form.processing && (
                                <LoaderCircle className="size-4 animate-spin" />
                            )}
                            Crear en la API
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function SeriesPage({ series, establishments, types }: Props) {
    const [open, setOpen] = useState(false);
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });

    return (
        <>
            <Head title="Series de comprobantes" />
            <div className="space-y-4">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <p className="text-sm text-muted-foreground">
                        La API administra los correlativos. Aquí se muestra el
                        último conocido, que solo aumenta. La serie
                        predeterminada de cada tipo es la que usará el punto de
                        venta.
                    </p>
                    <Can permission="settings.company.manage">
                        <Button
                            onClick={() => setOpen(true)}
                            disabled={establishments.length === 0}
                        >
                            <Plus />
                            Nuevas series
                        </Button>
                    </Can>
                </div>

                {series.length === 0 ? (
                    <EmptyState
                        icon={Hash}
                        title="No hay series"
                        description="Sincroniza las series de la API o crea nuevas (por ejemplo F001 y B001)."
                    />
                ) : (
                    <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Serie</TableHead>
                                    <TableHead>Comprobante</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Sucursal
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Último correlativo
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
                                {series.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell>
                                            <div className="flex items-center gap-2">
                                                <span className="font-mono font-medium">
                                                    {s.series}
                                                </span>
                                                {s.is_default && (
                                                    <Badge>
                                                        Predeterminada
                                                    </Badge>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {s.document_type_label}
                                            <span className="ml-1 text-xs text-muted-foreground">
                                                ({s.sunat_code})
                                            </span>
                                        </TableCell>
                                        <TableCell className="hidden md:table-cell">
                                            {s.establishment
                                                ? `${s.establishment.cod_local} · ${s.establishment.name}`
                                                : '—'}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {s.last_number}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-1">
                                                <StatusBadge
                                                    tone={
                                                        s.is_active
                                                            ? 'success'
                                                            : 'neutral'
                                                    }
                                                >
                                                    {s.is_active
                                                        ? 'Activa'
                                                        : 'Inactiva'}
                                                </StatusBadge>
                                                {!s.api_id && (
                                                    <StatusBadge tone="warning">
                                                        Solo local
                                                    </StatusBadge>
                                                )}
                                            </div>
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
                                                            aria-label={`Acciones de ${s.series}`}
                                                        >
                                                            <MoreHorizontal />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem
                                                            disabled={
                                                                s.is_default ||
                                                                !s.is_active
                                                            }
                                                            onSelect={() =>
                                                                post(
                                                                    configuration.series.default.url(
                                                                        s.id,
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            Marcar como
                                                            predeterminada
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            onSelect={() =>
                                                                post(
                                                                    configuration.series.toggle.url(
                                                                        s.id,
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            {s.is_active
                                                                ? 'Desactivar'
                                                                : 'Activar'}
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            variant="destructive"
                                                            disabled={
                                                                s.last_number >
                                                                0
                                                            }
                                                            onSelect={() =>
                                                                router.delete(
                                                                    configuration.series.destroy.url(
                                                                        s.id,
                                                                    ),
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            Eliminar (solo sin
                                                            uso)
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

            <CreateSeriesDialog
                open={open}
                onOpenChange={setOpen}
                establishments={establishments}
                types={types}
            />
        </>
    );
}
