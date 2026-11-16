import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import billing from '@/routes/billing';

type Point = {
    ubigeo: string;
    address: string;
    ruc: string;
    cod_local: string;
};
type GuideItem = {
    product_id?: number | null;
    code: string;
    description: string;
    quantity: string;
    unit: string;
};
type Driver = {
    doc_type: string;
    doc_number: string;
    first_name: string;
    last_name: string;
    license: string;
};

type Initial = {
    source: { type: string; id: number; label: string } | null;
    establishment_id: number | null;
    issue_date: string;
    transfer_date: string;
    delivery_to_carrier_date: string;
    transfer_reason: string;
    transport_mode: string;
    weight_unit: string;
    total_weight: string;
    packages: string;
    recipient: { doc_type: string; doc_number: string; name: string };
    start: Point;
    end: Point;
    items: GuideItem[];
};

type Props = {
    initial: Initial;
    establishments: { id: number; label: string }[];
    reasons: { value: string; label: string }[];
    documentTypes: { value: string; label: string; short: string }[];
};

const emptyDriver: Driver = {
    doc_type: '1',
    doc_number: '',
    first_name: '',
    last_name: '',
    license: '',
};

export default function GuideCreate({
    initial,
    establishments,
    reasons,
    documentTypes,
}: Props) {
    const form = useForm({
        source: initial.source
            ? { type: initial.source.type, id: initial.source.id }
            : null,
        establishment_id: initial.establishment_id
            ? String(initial.establishment_id)
            : String(establishments[0]?.id ?? ''),
        issue_date: initial.issue_date,
        transfer_date: initial.transfer_date,
        delivery_to_carrier_date: initial.delivery_to_carrier_date,
        transfer_reason: reasons.some(
            (r) => r.value === initial.transfer_reason,
        )
            ? initial.transfer_reason
            : (reasons[0]?.value ?? ''),
        transport_mode: initial.transport_mode,
        vehicle_m1l: false,
        total_weight: initial.total_weight,
        weight_unit: initial.weight_unit,
        packages: initial.packages,
        recipient: initial.recipient,
        start: initial.start,
        end: initial.end,
        carrier: { ruc: '', name: '', mtc: '' },
        vehicle: { plate: '', secondary: [] as string[] },
        drivers: [{ ...emptyDriver }] as Driver[],
        items:
            initial.items.length > 0
                ? initial.items
                : [{ code: '', description: '', quantity: '1', unit: 'NIU' }],
    });
    const errors = form.errors as Record<string, string>;
    const d = form.data;
    const isPublic = d.transport_mode === '01';
    const between = d.transfer_reason === '04';
    const err = (prefix: string) =>
        errors[prefix] ??
        Object.entries(errors).find(([k]) => k.startsWith(`${prefix}.`))?.[1];

    const setPoint = (
        point: 'start' | 'end',
        key: keyof Point,
        value: string,
    ) => form.setData(point, { ...d[point], [key]: value });
    const setItem = (index: number, key: keyof GuideItem, value: string) =>
        form.setData(
            'items',
            d.items.map((it, i) =>
                i === index ? { ...it, [key]: value } : it,
            ),
        );
    const setDriver = (index: number, key: keyof Driver, value: string) =>
        form.setData(
            'drivers',
            d.drivers.map((dr, i) =>
                i === index ? { ...dr, [key]: value } : dr,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            source: data.source ?? undefined,
            drivers: !isPublic && !data.vehicle_m1l ? data.drivers : [],
        }));
        form.post(billing.guides.store.url(), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Nueva guía de remisión" />
            <form
                onSubmit={submit}
                className="flex flex-1 flex-col gap-6 p-4 md:p-6"
            >
                <PageHeader
                    title="Nueva guía de remisión remitente"
                    description={
                        initial.source
                            ? `Prellenada desde la ${initial.source.type} ${initial.source.label}. Revisa los datos del traslado.`
                            : 'Completa los datos del traslado.'
                    }
                    actions={
                        <Button variant="outline" asChild>
                            <Link
                                href={billing.index({ query: { type: '09' } })}
                            >
                                Cancelar
                            </Link>
                        </Button>
                    }
                />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Traslado</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-3">
                        <Field
                            label="Sucursal (serie T)"
                            error={errors.establishment_id}
                        >
                            <Select
                                value={d.establishment_id}
                                onValueChange={(v) =>
                                    form.setData('establishment_id', v)
                                }
                            >
                                <SelectTrigger
                                    className="w-full"
                                    aria-label="Sucursal"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {establishments.map((e) => (
                                        <SelectItem
                                            key={e.id}
                                            value={String(e.id)}
                                        >
                                            {e.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field
                            label="Motivo de traslado"
                            error={errors.transfer_reason}
                            className="md:col-span-2"
                        >
                            <Select
                                value={d.transfer_reason}
                                onValueChange={(v) =>
                                    form.setData('transfer_reason', v)
                                }
                            >
                                <SelectTrigger
                                    className="w-full"
                                    aria-label="Motivo de traslado"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {reasons.map((r) => (
                                        <SelectItem
                                            key={r.value}
                                            value={r.value}
                                        >
                                            {r.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field
                            label="Fecha de emisión"
                            error={errors.issue_date}
                        >
                            <Input
                                type="date"
                                value={d.issue_date}
                                onChange={(e) =>
                                    form.setData('issue_date', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Fecha de traslado"
                            error={errors.transfer_date}
                        >
                            <Input
                                type="date"
                                value={d.transfer_date}
                                onChange={(e) =>
                                    form.setData(
                                        'transfer_date',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Peso total" error={errors.total_weight}>
                            <div className="flex gap-2">
                                <Input
                                    inputMode="decimal"
                                    value={d.total_weight}
                                    onChange={(e) =>
                                        form.setData(
                                            'total_weight',
                                            e.target.value,
                                        )
                                    }
                                    className="text-right tabular-nums"
                                />
                                <Select
                                    value={d.weight_unit}
                                    onValueChange={(v) =>
                                        form.setData('weight_unit', v)
                                    }
                                >
                                    <SelectTrigger
                                        className="w-24"
                                        aria-label="Unidad de peso"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="KGM">KGM</SelectItem>
                                        <SelectItem value="TNE">TNE</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </Field>
                        <Field
                            label="Bultos (opcional)"
                            error={errors.packages}
                        >
                            <Input
                                type="number"
                                min={1}
                                value={d.packages}
                                onChange={(e) =>
                                    form.setData('packages', e.target.value)
                                }
                            />
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Destinatario
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-[10rem_12rem_1fr]">
                        <Field
                            label="Documento"
                            error={errors['recipient.doc_type']}
                        >
                            <Select
                                value={d.recipient.doc_type}
                                onValueChange={(v) =>
                                    form.setData('recipient', {
                                        ...d.recipient,
                                        doc_type: v,
                                    })
                                }
                            >
                                <SelectTrigger
                                    className="w-full"
                                    aria-label="Tipo de documento"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {documentTypes.map((t) => (
                                        <SelectItem
                                            key={t.value}
                                            value={t.value}
                                        >
                                            {t.short}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field
                            label="Número"
                            error={errors['recipient.doc_number']}
                        >
                            <Input
                                value={d.recipient.doc_number}
                                onChange={(e) =>
                                    form.setData('recipient', {
                                        ...d.recipient,
                                        doc_number: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Nombre o razón social"
                            error={errors['recipient.name']}
                        >
                            <Input
                                value={d.recipient.name}
                                onChange={(e) =>
                                    form.setData('recipient', {
                                        ...d.recipient,
                                        name: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </CardContent>
                </Card>

                <div className="grid gap-6 lg:grid-cols-2">
                    {(['start', 'end'] as const).map((point) => (
                        <Card key={point}>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    {point === 'start'
                                        ? 'Punto de partida'
                                        : 'Punto de llegada'}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-[8rem_1fr]">
                                <Field
                                    label="Ubigeo"
                                    error={errors[`${point}.ubigeo`]}
                                >
                                    <Input
                                        inputMode="numeric"
                                        maxLength={6}
                                        value={d[point].ubigeo}
                                        onChange={(e) =>
                                            setPoint(
                                                point,
                                                'ubigeo',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Dirección"
                                    error={errors[`${point}.address`]}
                                >
                                    <Input
                                        value={d[point].address}
                                        onChange={(e) =>
                                            setPoint(
                                                point,
                                                'address',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                {between && (
                                    <>
                                        <Field
                                            label="RUC"
                                            error={errors[`${point}.ruc`]}
                                        >
                                            <Input
                                                inputMode="numeric"
                                                maxLength={11}
                                                value={d[point].ruc}
                                                onChange={(e) =>
                                                    setPoint(
                                                        point,
                                                        'ruc',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Código de local"
                                            error={errors[`${point}.cod_local`]}
                                        >
                                            <Input
                                                inputMode="numeric"
                                                maxLength={4}
                                                value={d[point].cod_local}
                                                onChange={(e) =>
                                                    setPoint(
                                                        point,
                                                        'cod_local',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    </>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Transporte</CardTitle>
                        <CardDescription>
                            Público: lo traslada un transportista con RUC.
                            Privado: con vehículo y conductor propios.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            value={d.transport_mode}
                            onValueChange={(v) =>
                                v && form.setData('transport_mode', v)
                            }
                            className="w-full max-w-md"
                        >
                            <ToggleGroupItem value="01" className="flex-1">
                                Público (01)
                            </ToggleGroupItem>
                            <ToggleGroupItem value="02" className="flex-1">
                                Privado (02)
                            </ToggleGroupItem>
                        </ToggleGroup>

                        {isPublic ? (
                            <div className="grid gap-4 md:grid-cols-[12rem_1fr_10rem_12rem]">
                                <Field
                                    label="RUC del transportista"
                                    error={errors['carrier.ruc']}
                                >
                                    <Input
                                        inputMode="numeric"
                                        maxLength={11}
                                        value={d.carrier.ruc}
                                        onChange={(e) =>
                                            form.setData('carrier', {
                                                ...d.carrier,
                                                ruc: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Razón social"
                                    error={errors['carrier.name']}
                                >
                                    <Input
                                        value={d.carrier.name}
                                        onChange={(e) =>
                                            form.setData('carrier', {
                                                ...d.carrier,
                                                name: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Registro MTC"
                                    error={errors['carrier.mtc']}
                                >
                                    <Input
                                        value={d.carrier.mtc}
                                        onChange={(e) =>
                                            form.setData('carrier', {
                                                ...d.carrier,
                                                mtc: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Entrega al transportista"
                                    error={errors.delivery_to_carrier_date}
                                >
                                    <Input
                                        type="date"
                                        value={d.delivery_to_carrier_date}
                                        onChange={(e) =>
                                            form.setData(
                                                'delivery_to_carrier_date',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        ) : (
                            <div className="space-y-4">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={d.vehicle_m1l}
                                        onCheckedChange={(v) =>
                                            form.setData(
                                                'vehicle_m1l',
                                                v === true,
                                            )
                                        }
                                    />
                                    Vehículo menor (categoría M1 o L): sin placa
                                    ni conductor
                                </label>
                                {!d.vehicle_m1l && (
                                    <>
                                        <div className="grid gap-4 md:grid-cols-3">
                                            <Field
                                                label="Placa"
                                                error={errors['vehicle.plate']}
                                            >
                                                <Input
                                                    className="uppercase"
                                                    value={d.vehicle.plate}
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'vehicle',
                                                            {
                                                                ...d.vehicle,
                                                                plate: e.target
                                                                    .value,
                                                            },
                                                        )
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                label="Placa secundaria (opcional)"
                                                error={err('vehicle.secondary')}
                                            >
                                                <Input
                                                    className="uppercase"
                                                    value={
                                                        d.vehicle
                                                            .secondary[0] ?? ''
                                                    }
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'vehicle',
                                                            {
                                                                ...d.vehicle,
                                                                secondary: e
                                                                    .target
                                                                    .value
                                                                    ? [
                                                                          e
                                                                              .target
                                                                              .value,
                                                                      ]
                                                                    : [],
                                                            },
                                                        )
                                                    }
                                                />
                                            </Field>
                                        </div>
                                        {d.drivers.map((driver, index) => (
                                            <div
                                                key={index}
                                                className="grid gap-3 rounded-md border p-3 md:grid-cols-[7rem_10rem_1fr_1fr_9rem_auto] md:items-end"
                                            >
                                                <Field
                                                    label={
                                                        index === 0
                                                            ? 'Conductor principal'
                                                            : 'Conductor secundario'
                                                    }
                                                >
                                                    <Select
                                                        value={driver.doc_type}
                                                        onValueChange={(v) =>
                                                            setDriver(
                                                                index,
                                                                'doc_type',
                                                                v,
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger
                                                            className="w-full"
                                                            aria-label="Documento del conductor"
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="1">
                                                                DNI
                                                            </SelectItem>
                                                            <SelectItem value="4">
                                                                Carné ext.
                                                            </SelectItem>
                                                            <SelectItem value="7">
                                                                Pasaporte
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </Field>
                                                <Field label="Número">
                                                    <Input
                                                        value={
                                                            driver.doc_number
                                                        }
                                                        onChange={(e) =>
                                                            setDriver(
                                                                index,
                                                                'doc_number',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </Field>
                                                <Field label="Nombres">
                                                    <Input
                                                        value={
                                                            driver.first_name
                                                        }
                                                        onChange={(e) =>
                                                            setDriver(
                                                                index,
                                                                'first_name',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </Field>
                                                <Field label="Apellidos">
                                                    <Input
                                                        value={driver.last_name}
                                                        onChange={(e) =>
                                                            setDriver(
                                                                index,
                                                                'last_name',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </Field>
                                                <Field label="Licencia">
                                                    <Input
                                                        className="uppercase"
                                                        value={driver.license}
                                                        onChange={(e) =>
                                                            setDriver(
                                                                index,
                                                                'license',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </Field>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Quitar conductor"
                                                    disabled={
                                                        d.drivers.length === 1
                                                    }
                                                    onClick={() =>
                                                        form.setData(
                                                            'drivers',
                                                            d.drivers.filter(
                                                                (_, i) =>
                                                                    i !== index,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>
                                        ))}
                                        <InputError message={err('drivers')} />
                                        {d.drivers.length < 3 && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    form.setData('drivers', [
                                                        ...d.drivers,
                                                        { ...emptyDriver },
                                                    ])
                                                }
                                            >
                                                <Plus /> Agregar conductor
                                            </Button>
                                        )}
                                    </>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Bienes trasladados
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2">
                        {d.items.map((item, index) => (
                            <div
                                key={index}
                                className="grid gap-2 sm:grid-cols-[9rem_1fr_7rem_6rem_auto] sm:items-center"
                            >
                                <Input
                                    aria-label="Código"
                                    placeholder="Código"
                                    value={item.code}
                                    onChange={(e) =>
                                        setItem(index, 'code', e.target.value)
                                    }
                                />
                                <Input
                                    aria-label="Descripción"
                                    placeholder="Descripción"
                                    value={item.description}
                                    onChange={(e) =>
                                        setItem(
                                            index,
                                            'description',
                                            e.target.value,
                                        )
                                    }
                                />
                                <Input
                                    aria-label="Cantidad"
                                    inputMode="decimal"
                                    className="text-right tabular-nums"
                                    value={item.quantity}
                                    onChange={(e) =>
                                        setItem(
                                            index,
                                            'quantity',
                                            e.target.value,
                                        )
                                    }
                                />
                                <Input
                                    aria-label="Unidad"
                                    className="uppercase"
                                    value={item.unit}
                                    onChange={(e) =>
                                        setItem(index, 'unit', e.target.value)
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Quitar bien"
                                    disabled={d.items.length === 1}
                                    onClick={() =>
                                        form.setData(
                                            'items',
                                            d.items.filter(
                                                (_, i) => i !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        ))}
                        <InputError message={err('items')} />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                form.setData('items', [
                                    ...d.items,
                                    {
                                        code: '',
                                        description: '',
                                        quantity: '1',
                                        unit: 'NIU',
                                    },
                                ])
                            }
                        >
                            <Plus /> Agregar bien
                        </Button>
                    </CardContent>
                </Card>

                <div className="flex justify-end">
                    <Button type="submit" size="lg" disabled={form.processing}>
                        {form.processing && (
                            <LoaderCircle className="animate-spin" />
                        )}
                        Emitir guía de remisión
                    </Button>
                </div>
            </form>
        </>
    );
}

function Field({
    label,
    error,
    className,
    children,
}: {
    label: string;
    error?: string;
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <div className={`grid gap-2 ${className ?? ''}`}>
            <Label>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

GuideCreate.layout = {
    breadcrumbs: [{ title: 'Comprobantes', href: billing.index() }],
};
