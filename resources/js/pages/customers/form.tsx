import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    BadgeCheck,
    LoaderCircle,
    Plus,
    Search,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/shared/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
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
import { formatDateTime } from '@/lib/dates';
import { HttpError, postJson } from '@/lib/http';
import customers from '@/routes/customers';
import type {
    CustomerAddressForm,
    CustomerForm,
    DocumentTypeOption,
    LookupResult,
} from '@/types';

type Props = {
    customer: CustomerForm | null;
    documentTypes: DocumentTypeOption[];
    priceLists: { id: number; name: string }[];
    canLookup: boolean;
};

type FormData = {
    document_type: string;
    document_number: string;
    name: string;
    trade_name: string;
    email: string;
    phone: string;
    price_list_id: string;
    credit_limit: string;
    credit_days: string;
    source: string;
    taxpayer_status: string;
    taxpayer_condition: string;
    addresses: CustomerAddressForm[];
};

const BASE_PRICE = 'base';

export default function CustomerFormPage({
    customer,
    documentTypes,
    priceLists,
    canLookup,
}: Props) {
    const editing = customer !== null;
    const form = useForm<FormData>({
        document_type: customer?.document_type ?? '6',
        document_number: customer?.document_number ?? '',
        name: customer?.name ?? '',
        trade_name: customer?.trade_name ?? '',
        email: customer?.email ?? '',
        phone: customer?.phone ?? '',
        price_list_id: customer?.price_list_id
            ? String(customer.price_list_id)
            : BASE_PRICE,
        credit_limit: customer?.credit_limit
            ? String(Number(customer.credit_limit))
            : '',
        credit_days: customer?.credit_days ? String(customer.credit_days) : '',
        source: 'manual',
        taxpayer_status: customer?.taxpayer_status ?? '',
        taxpayer_condition: customer?.taxpayer_condition ?? '',
        addresses: customer?.addresses ?? [],
    });
    const errors = form.errors as Record<string, string>;
    const [looking, setLooking] = useState(false);
    const [lookup, setLookup] = useState<LookupResult | null>(null);
    const [lookupError, setLookupError] = useState<string | null>(null);
    const selectedType = documentTypes.find(
        (t) => t.value === form.data.document_type,
    );
    const isRuc = form.data.document_type === '6';

    const runLookup = async () => {
        setLooking(true);
        setLookup(null);
        setLookupError(null);

        try {
            setLookup(
                await postJson<LookupResult>(customers.lookup.url(), {
                    document_type: form.data.document_type,
                    document_number: form.data.document_number,
                }),
            );
        } catch (e) {
            setLookupError(
                e instanceof HttpError
                    ? e.firstError()
                    : 'No se pudo consultar.',
            );
        } finally {
            setLooking(false);
        }
    };

    const useLookup = () => {
        const data = lookup?.data;

        if (!data) {
            return;
        }

        form.setData((current) => ({
            ...current,
            name: data.name,
            trade_name: data.trade_name ?? current.trade_name,
            taxpayer_status: data.status ?? '',
            taxpayer_condition: data.condition ?? '',
            source: 'consulta_api',
            addresses: data.address
                ? [
                      {
                          address: data.address,
                          ubigeo: data.ubigeo,
                          is_fiscal: true,
                      },
                      ...current.addresses.filter((a) => !a.is_fiscal),
                  ]
                : current.addresses,
        }));
        setLookup(null);
    };

    const setAddress = (index: number, changes: Partial<CustomerAddressForm>) =>
        form.setData(
            'addresses',
            form.data.addresses.map((a, i) =>
                i === index
                    ? { ...a, ...changes }
                    : changes.is_fiscal
                      ? { ...a, is_fiscal: false }
                      : a,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            price_list_id:
                data.price_list_id === BASE_PRICE ? null : data.price_list_id,
            ...(editing
                ? { document_type: undefined, document_number: undefined }
                : {}),
        }));

        if (customer) {
            form.put(customers.update.url(customer.id));
        } else {
            form.post(customers.store.url());
        }
    };

    return (
        <>
            <Head
                title={editing ? `Editar ${customer.name}` : 'Nuevo cliente'}
            />
            <form
                onSubmit={submit}
                className="flex flex-1 flex-col gap-6 p-4 md:p-6"
            >
                <PageHeader
                    title={editing ? customer.name : 'Nuevo cliente'}
                    description={
                        editing
                            ? `${selectedType?.label} ${customer.document_number}`
                            : 'Consulta el DNI o RUC para traer los datos oficiales.'
                    }
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={customers.index()}>Volver</Link>
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && (
                                    <LoaderCircle className="size-4 animate-spin" />
                                )}
                                {editing
                                    ? 'Guardar cambios'
                                    : 'Registrar cliente'}
                            </Button>
                        </>
                    }
                />

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>Identificación</CardTitle>
                                {editing && (
                                    <CardDescription>
                                        El documento no se cambia: identifica al
                                        cliente en sus comprobantes.
                                    </CardDescription>
                                )}
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-[12rem_1fr_auto] sm:items-end">
                                    <div className="grid gap-2">
                                        <Label htmlFor="document_type">
                                            Tipo de documento
                                        </Label>
                                        <Select
                                            value={form.data.document_type}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'document_type',
                                                    value,
                                                )
                                            }
                                            disabled={editing}
                                        >
                                            <SelectTrigger
                                                id="document_type"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {documentTypes.map((t) => (
                                                    <SelectItem
                                                        key={t.value}
                                                        value={t.value}
                                                    >
                                                        {t.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="document_number">
                                            Número
                                        </Label>
                                        <Input
                                            id="document_number"
                                            value={form.data.document_number}
                                            onChange={(e) =>
                                                form.setData(
                                                    'document_number',
                                                    e.target.value.toUpperCase(),
                                                )
                                            }
                                            onKeyDown={(e) => {
                                                if (
                                                    e.key === 'Enter' &&
                                                    selectedType?.lookup &&
                                                    canLookup &&
                                                    !editing
                                                ) {
                                                    e.preventDefault();
                                                    void runLookup();
                                                }
                                            }}
                                            inputMode={
                                                isRuc ||
                                                form.data.document_type === '1'
                                                    ? 'numeric'
                                                    : 'text'
                                            }
                                            maxLength={isRuc ? 11 : 15}
                                            disabled={editing}
                                            required
                                            autoFocus={!editing}
                                            className="font-mono"
                                        />
                                    </div>
                                    {!editing && selectedType?.lookup && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={runLookup}
                                            disabled={
                                                !canLookup ||
                                                looking ||
                                                form.data.document_number === ''
                                            }
                                        >
                                            {looking ? (
                                                <LoaderCircle className="size-4 animate-spin" />
                                            ) : (
                                                <Search />
                                            )}
                                            Consultar
                                        </Button>
                                    )}
                                </div>
                                <InputError
                                    message={
                                        form.errors.document_number ??
                                        lookupError ??
                                        undefined
                                    }
                                />
                                {!canLookup &&
                                    !editing &&
                                    selectedType?.lookup && (
                                        <p className="text-xs text-muted-foreground">
                                            Configura la integración con la API
                                            SUNAT para consultar DNI y RUC.
                                        </p>
                                    )}

                                {lookup && (
                                    <Alert
                                        variant={
                                            lookup.found &&
                                            lookup.warnings.length === 0
                                                ? 'default'
                                                : 'destructive'
                                        }
                                    >
                                        {lookup.found ? (
                                            <BadgeCheck />
                                        ) : (
                                            <AlertTriangle />
                                        )}
                                        <AlertTitle>
                                            {lookup.found
                                                ? lookup.data?.name
                                                : 'No encontrado'}
                                        </AlertTitle>
                                        <AlertDescription className="space-y-2">
                                            {lookup.data && (
                                                <dl className="grid gap-1 text-sm sm:grid-cols-[8rem_1fr]">
                                                    {lookup.data.trade_name && (
                                                        <>
                                                            <dt className="text-muted-foreground">
                                                                Nombre comercial
                                                            </dt>
                                                            <dd>
                                                                {
                                                                    lookup.data
                                                                        .trade_name
                                                                }
                                                            </dd>
                                                        </>
                                                    )}
                                                    {lookup.data.address && (
                                                        <>
                                                            <dt className="text-muted-foreground">
                                                                Dirección
                                                            </dt>
                                                            <dd>
                                                                {
                                                                    lookup.data
                                                                        .address
                                                                }
                                                            </dd>
                                                        </>
                                                    )}
                                                    {lookup.data.status && (
                                                        <>
                                                            <dt className="text-muted-foreground">
                                                                Estado
                                                            </dt>
                                                            <dd>
                                                                {
                                                                    lookup.data
                                                                        .status
                                                                }
                                                            </dd>
                                                        </>
                                                    )}
                                                    {lookup.data.condition && (
                                                        <>
                                                            <dt className="text-muted-foreground">
                                                                Condición
                                                            </dt>
                                                            <dd>
                                                                {
                                                                    lookup.data
                                                                        .condition
                                                                }
                                                            </dd>
                                                        </>
                                                    )}
                                                </dl>
                                            )}
                                            {lookup.warnings.map((warning) => (
                                                <p key={warning}>{warning}</p>
                                            ))}
                                            {lookup.existing ? (
                                                <p>
                                                    Este cliente ya está
                                                    registrado como «
                                                    {lookup.existing.name}».{' '}
                                                    <Link
                                                        href={customers.edit(
                                                            lookup.existing.id,
                                                        )}
                                                        className="font-medium underline"
                                                    >
                                                        Ir al cliente
                                                    </Link>
                                                </p>
                                            ) : (
                                                lookup.found && (
                                                    <div className="flex gap-2 pt-1">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={useLookup}
                                                        >
                                                            Usar estos datos
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                setLookup(null)
                                                            }
                                                        >
                                                            Descartar
                                                        </Button>
                                                    </div>
                                                )
                                            )}
                                        </AlertDescription>
                                    </Alert>
                                )}

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2 sm:col-span-2">
                                        <Label htmlFor="name">
                                            {isRuc
                                                ? 'Razón social'
                                                : 'Nombres y apellidos'}
                                        </Label>
                                        <Input
                                            id="name"
                                            value={form.data.name}
                                            onChange={(e) =>
                                                form.setData(
                                                    'name',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={form.errors.name}
                                        />
                                    </div>
                                    {isRuc && (
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="trade_name">
                                                Nombre comercial{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    (opcional)
                                                </span>
                                            </Label>
                                            <Input
                                                id="trade_name"
                                                value={form.data.trade_name}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'trade_name',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                    )}
                                    <div className="grid gap-2">
                                        <Label htmlFor="email">
                                            Correo{' '}
                                            <span className="font-normal text-muted-foreground">
                                                (para enviarle comprobantes)
                                            </span>
                                        </Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            value={form.data.email}
                                            onChange={(e) =>
                                                form.setData(
                                                    'email',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.email}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="phone">Teléfono</Label>
                                        <Input
                                            id="phone"
                                            value={form.data.phone}
                                            onChange={(e) =>
                                                form.setData(
                                                    'phone',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.phone}
                                        />
                                    </div>
                                </div>
                                {customer?.verified_at && (
                                    <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <BadgeCheck className="size-3.5 text-info" />{' '}
                                        Datos verificados en SUNAT/RENIEC el{' '}
                                        {formatDateTime(customer.verified_at)}
                                        {customer.taxpayer_status &&
                                            ` · ${customer.taxpayer_status}`}
                                        {customer.taxpayer_condition &&
                                            ` · ${customer.taxpayer_condition}`}
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Direcciones</CardTitle>
                                <CardDescription>
                                    La dirección fiscal se imprime en la
                                    factura.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {form.data.addresses.length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        Sin direcciones registradas.
                                    </p>
                                )}
                                {form.data.addresses.map((address, index) => (
                                    <div
                                        key={index}
                                        className="grid gap-2 rounded-lg bg-muted/40 p-3 sm:grid-cols-[1fr_8rem_auto] sm:items-center"
                                    >
                                        <Input
                                            aria-label="Dirección"
                                            value={address.address}
                                            onChange={(e) =>
                                                setAddress(index, {
                                                    address: e.target.value,
                                                })
                                            }
                                            placeholder="Dirección"
                                            required
                                        />
                                        <Input
                                            aria-label="Ubigeo"
                                            value={address.ubigeo ?? ''}
                                            onChange={(e) =>
                                                setAddress(index, {
                                                    ubigeo: e.target.value,
                                                })
                                            }
                                            placeholder="Ubigeo"
                                            maxLength={6}
                                            inputMode="numeric"
                                            className="tabular-nums"
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() =>
                                                form.setData(
                                                    'addresses',
                                                    form.data.addresses.filter(
                                                        (_, i) => i !== index,
                                                    ),
                                                )
                                            }
                                            aria-label="Quitar dirección"
                                        >
                                            <Trash2 />
                                        </Button>
                                        <label className="flex items-center gap-2 text-sm sm:col-span-3">
                                            <Checkbox
                                                checked={address.is_fiscal}
                                                onCheckedChange={(checked) =>
                                                    setAddress(index, {
                                                        is_fiscal:
                                                            checked === true,
                                                    })
                                                }
                                            />
                                            Dirección fiscal
                                        </label>
                                        <InputError
                                            className="sm:col-span-3"
                                            message={
                                                errors[
                                                    `addresses.${index}.address`
                                                ] ??
                                                errors[
                                                    `addresses.${index}.ubigeo`
                                                ]
                                            }
                                        />
                                    </div>
                                ))}
                            </CardContent>
                            <CardFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={form.data.addresses.length >= 10}
                                    onClick={() =>
                                        form.setData('addresses', [
                                            ...form.data.addresses,
                                            {
                                                address: '',
                                                ubigeo: null,
                                                is_fiscal:
                                                    form.data.addresses
                                                        .length === 0,
                                            },
                                        ])
                                    }
                                >
                                    <Plus /> Agregar dirección
                                </Button>
                            </CardFooter>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Condiciones comerciales</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="price_list_id">
                                        Lista de precios
                                    </Label>
                                    <Select
                                        value={form.data.price_list_id}
                                        onValueChange={(value) =>
                                            form.setData('price_list_id', value)
                                        }
                                    >
                                        <SelectTrigger
                                            id="price_list_id"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={BASE_PRICE}>
                                                Precio de venta (base)
                                            </SelectItem>
                                            {priceLists.map((list) => (
                                                <SelectItem
                                                    key={list.id}
                                                    value={String(list.id)}
                                                >
                                                    {list.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={form.errors.price_list_id}
                                    />
                                </div>
                                <div className="grid grid-cols-2 gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="credit_limit">
                                            Límite de crédito
                                        </Label>
                                        <Input
                                            id="credit_limit"
                                            type="number"
                                            step="0.01"
                                            min={0}
                                            value={form.data.credit_limit}
                                            onChange={(e) =>
                                                form.setData(
                                                    'credit_limit',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Sin crédito"
                                            className="tabular-nums"
                                        />
                                        <InputError
                                            message={form.errors.credit_limit}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="credit_days">
                                            Días de crédito
                                        </Label>
                                        <Input
                                            id="credit_days"
                                            type="number"
                                            min={0}
                                            max={365}
                                            value={form.data.credit_days}
                                            onChange={(e) =>
                                                form.setData(
                                                    'credit_days',
                                                    e.target.value,
                                                )
                                            }
                                            className="tabular-nums"
                                        />
                                        <InputError
                                            message={form.errors.credit_days}
                                        />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {customer && !customer.is_final_consumer && (
                            <AlertDialog>
                                <AlertDialogTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="w-full text-destructive"
                                    >
                                        <Trash2 /> Eliminar cliente
                                    </Button>
                                </AlertDialogTrigger>
                                <AlertDialogContent>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>
                                            ¿Eliminar a «{customer.name}»?
                                        </AlertDialogTitle>
                                        <AlertDialogDescription>
                                            Dejará de aparecer en el sistema;
                                            sus ventas y comprobantes se
                                            conservan. Si lo vuelves a registrar
                                            con el mismo documento, se
                                            restaurará.
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>
                                    <AlertDialogFooter>
                                        <AlertDialogCancel>
                                            Cancelar
                                        </AlertDialogCancel>
                                        <AlertDialogAction
                                            className="bg-destructive text-white hover:bg-destructive/90"
                                            onClick={() =>
                                                router.delete(
                                                    customers.destroy.url(
                                                        customer.id,
                                                    ),
                                                )
                                            }
                                        >
                                            Eliminar
                                        </AlertDialogAction>
                                    </AlertDialogFooter>
                                </AlertDialogContent>
                            </AlertDialog>
                        )}
                    </div>
                </div>
            </form>
        </>
    );
}

CustomerFormPage.layout = {
    breadcrumbs: [{ title: 'Clientes', href: customers.index() }],
};
