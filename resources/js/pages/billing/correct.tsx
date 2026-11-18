import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, LoaderCircle } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatQuantity } from '@/lib/quantity';
import billing from '@/routes/billing';

type Item = {
    id: number;
    line: number;
    code: string;
    description: string;
    unit_code: string;
    sunat_product_code: string | null;
    quantity: string;
    total: string;
};

type Props = {
    document: {
        id: number;
        number: string;
        type: string;
        type_label: string;
        is_note: boolean;
        status: string;
        status_label: string;
        in_api: boolean;
        error: string | null;
        sunat_code: string | null;
        customer: {
            doc_type: string;
            doc_number: string;
            name: string;
            address: string | null;
        };
        reason_description: string | null;
        items: Item[];
    };
    documentTypes: { value: string; label: string; short: string }[];
    correctable: boolean;
};

/**
 * Corrección de un comprobante rechazado o con error (F20). No se cambian
 * importes: para eso están las notas de crédito y débito.
 */
export default function CorrectDocument({
    document: doc,
    documentTypes,
    correctable,
}: Props) {
    const form = useForm({
        customer: {
            doc_type: doc.customer.doc_type,
            doc_number: doc.customer.doc_number,
            name: doc.customer.name,
            address: doc.customer.address ?? '',
        },
        items: doc.items.map((i) => ({
            id: i.id,
            description: i.description,
            unit_code: i.unit_code,
            code: i.code,
            sunat_product_code: i.sunat_product_code ?? '',
        })),
        reason_description: doc.reason_description ?? '',
    });
    const errors = form.errors as Record<string, string>;
    const firstItemError = Object.entries(errors).find(([k]) =>
        k.startsWith('items.'),
    )?.[1];

    const setCustomer = (key: keyof typeof form.data.customer, value: string) =>
        form.setData('customer', { ...form.data.customer, [key]: value });
    const setItem = (
        index: number,
        key: 'description' | 'unit_code' | 'code' | 'sunat_product_code',
        value: string,
    ) =>
        form.setData(
            'items',
            form.data.items.map((it, i) =>
                i === index ? { ...it, [key]: value } : it,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            reason_description: doc.is_note
                ? data.reason_description
                : undefined,
        }));
        form.put(billing.correct.update.url(doc.id), { preserveScroll: true });
    };

    return (
        <>
            <Head title={`Corregir ${doc.number}`} />
            <form
                onSubmit={submit}
                className="flex flex-1 flex-col gap-6 p-4 md:p-6"
            >
                <PageHeader
                    title={`Corregir ${doc.type_label} ${doc.number}`}
                    description={
                        doc.in_api
                            ? 'Se enviará la corrección a la API (PUT) y se reenviará a SUNAT automáticamente.'
                            : 'El comprobante no llegó a registrarse en la API: se corregirá y se volverá a emitir.'
                    }
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={billing.show(doc.id)}>Volver</Link>
                        </Button>
                    }
                />

                <Alert variant={correctable ? 'default' : 'destructive'}>
                    <AlertTriangle />
                    <AlertTitle>
                        {doc.status_label}
                        {doc.sunat_code && ` (${doc.sunat_code})`}
                    </AlertTitle>
                    <AlertDescription>
                        {correctable
                            ? (doc.error ?? 'Revisa los datos y corrige.')
                            : 'Este comprobante no se puede corregir en su estado actual.'}
                    </AlertDescription>
                </Alert>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Cliente</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-[10rem_1fr]">
                        <div className="grid gap-2">
                            <Label htmlFor="c-type">Documento</Label>
                            <Select
                                value={form.data.customer.doc_type}
                                onValueChange={(v) =>
                                    setCustomer('doc_type', v)
                                }
                            >
                                <SelectTrigger id="c-type" className="w-full">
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
                            <InputError message={errors['customer.doc_type']} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="c-number">Número</Label>
                            <Input
                                id="c-number"
                                value={form.data.customer.doc_number}
                                onChange={(e) =>
                                    setCustomer('doc_number', e.target.value)
                                }
                            />
                            <InputError
                                message={errors['customer.doc_number']}
                            />
                        </div>
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor="c-name">
                                Nombre o razón social
                            </Label>
                            <Input
                                id="c-name"
                                value={form.data.customer.name}
                                onChange={(e) =>
                                    setCustomer('name', e.target.value)
                                }
                            />
                            <InputError message={errors['customer.name']} />
                        </div>
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor="c-address">Dirección</Label>
                            <Input
                                id="c-address"
                                value={form.data.customer.address}
                                onChange={(e) =>
                                    setCustomer('address', e.target.value)
                                }
                            />
                            <InputError message={errors['customer.address']} />
                        </div>
                    </CardContent>
                </Card>

                {doc.is_note && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Sustento (des_motivo)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Input
                                aria-label="Sustento"
                                value={form.data.reason_description}
                                maxLength={250}
                                onChange={(e) =>
                                    form.setData(
                                        'reason_description',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={errors.reason_description} />
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Ítems</CardTitle>
                        <CardDescription>
                            Se corrigen descripción, unidad y códigos. Las
                            cantidades y los importes no cambian.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {doc.items.map((item, index) => (
                            <div
                                key={item.id}
                                className="grid gap-2 rounded-lg bg-muted/40 p-3 md:grid-cols-[1fr_6rem_9rem_9rem] md:items-end"
                            >
                                <div className="grid gap-1.5">
                                    <Label className="text-xs">
                                        Descripción · línea {item.line}
                                    </Label>
                                    <Input
                                        value={
                                            form.data.items[index].description
                                        }
                                        onChange={(e) =>
                                            setItem(
                                                index,
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label className="text-xs">Unidad</Label>
                                    <Input
                                        value={form.data.items[index].unit_code}
                                        className="uppercase"
                                        onChange={(e) =>
                                            setItem(
                                                index,
                                                'unit_code',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label className="text-xs">Código</Label>
                                    <Input
                                        value={form.data.items[index].code}
                                        onChange={(e) =>
                                            setItem(
                                                index,
                                                'code',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label className="text-xs">
                                        Código SUNAT
                                    </Label>
                                    <Input
                                        value={
                                            form.data.items[index]
                                                .sunat_product_code
                                        }
                                        onChange={(e) =>
                                            setItem(
                                                index,
                                                'sunat_product_code',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="text-xs text-muted-foreground md:col-span-4">
                                    Cantidad {formatQuantity(item.quantity)} ·
                                    Total <Money amount={item.total} />
                                </div>
                            </div>
                        ))}
                        <InputError
                            message={firstItemError ?? errors.document}
                        />
                    </CardContent>
                </Card>

                <div className="flex justify-end">
                    <Button
                        type="submit"
                        size="lg"
                        disabled={!correctable || form.processing}
                    >
                        {form.processing && (
                            <LoaderCircle className="animate-spin" />
                        )}
                        {doc.in_api
                            ? 'Corregir y reenviar'
                            : 'Corregir y emitir'}
                    </Button>
                </div>
            </form>
        </>
    );
}

CorrectDocument.layout = {
    breadcrumbs: [{ title: 'Comprobantes', href: billing.index() }],
};
