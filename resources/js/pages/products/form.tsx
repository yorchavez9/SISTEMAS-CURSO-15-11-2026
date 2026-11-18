import { Head, Link, router, useForm } from '@inertiajs/react';
import { ImagePlus, LoaderCircle, Plus, Star, Trash2, X } from 'lucide-react';
import type { ChangeEvent, FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { SunatCodeCombobox } from '@/components/catalog/sunat-code-combobox';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/shared/page-header';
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
import { Textarea } from '@/components/ui/textarea';
import { formatMoney } from '@/lib/money';
import products from '@/routes/products';
import type { Option, ProductForm, UnitOption } from '@/types';

type Props = {
    product: ProductForm | null;
    categories: Option[];
    units: UnitOption[];
    priceLists: { id: number; name: string }[];
    igvAffectations: { value: string; label: string }[];
    igvRate: number;
    maxImages: number;
};

type FormData = {
    /** Imagen opcional al crear (al editar se gestionan aparte). */
    image: File | null;
    code: string;
    name: string;
    description: string;
    type: 'bien' | 'servicio';
    category_id: string;
    unit_id: string;
    sunat_product_code: string;
    igv_affectation: string;
    icbper_applies: boolean;
    purchase_price: string;
    sale_price: string;
    min_price: string;
    tracks_stock: boolean;
    barcodes: string[];
    prices: { price_list_id: string; price: string }[];
};

const NONE = 'ninguna';

function trimDecimals(value: string | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    return String(Number(value));
}

export default function ProductFormPage({
    product,
    categories,
    units,
    priceLists,
    igvAffectations,
    igvRate,
    maxImages,
}: Props) {
    const editing = product !== null;
    const [newBarcode, setNewBarcode] = useState('');
    const form = useForm<FormData>({
        code: product?.code ?? '',
        name: product?.name ?? '',
        description: product?.description ?? '',
        type: product?.type ?? 'bien',
        category_id: product?.category_id ? String(product.category_id) : NONE,
        unit_id: product
            ? String(product.unit_id)
            : String(units.find((u) => u.label.includes('(NIU)'))?.id ?? ''),
        sunat_product_code: product?.sunat_product_code ?? '',
        igv_affectation: product?.igv_affectation ?? '10',
        icbper_applies: product?.icbper_applies ?? false,
        purchase_price: trimDecimals(product?.purchase_price),
        sale_price: trimDecimals(product?.sale_price),
        min_price: trimDecimals(product?.min_price),
        tracks_stock: product?.tracks_stock ?? true,
        barcodes: product?.barcodes ?? [],
        prices: (product?.prices ?? []).map((p) => ({
            price_list_id: String(p.price_list_id),
            price: trimDecimals(p.price),
        })),
        image: null,
    });
    // Vista previa local de la imagen elegida al crear.
    const [preview, setPreview] = useState<string | null>(null);
    useEffect(
        () => () => {
            if (preview) {
                URL.revokeObjectURL(preview);
            }
        },
        [preview],
    );
    const pickNewImage = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;
        form.setData('image', file);
        setPreview(file ? URL.createObjectURL(file) : null);
        event.target.value = '';
    };
    const errors = form.errors as Record<string, string>;
    const taxed =
        form.data.igv_affectation === '10' ||
        form.data.igv_affectation === '17';
    const salePrice = Number(form.data.sale_price || 0);
    const margin =
        Number(form.data.purchase_price || 0) > 0
            ? ((salePrice - Number(form.data.purchase_price)) / salePrice) * 100
            : null;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            category_id: data.category_id === NONE ? null : data.category_id,
            tracks_stock: data.type === 'bien' && data.tracks_stock,
        }));

        if (product) {
            form.put(products.update.url(product.id), { preserveScroll: true });
        } else {
            form.post(products.store.url());
        }
    };

    const setType = (type: 'bien' | 'servicio') => {
        const serviceUnit = units.find((u) => u.label.includes('(ZZ)'));
        const goodsUnit = units.find((u) => u.label.includes('(NIU)'));
        form.setData((data) => ({
            ...data,
            type,
            tracks_stock: type === 'bien',
            unit_id:
                type === 'servicio' && serviceUnit
                    ? String(serviceUnit.id)
                    : type === 'bien' &&
                        goodsUnit &&
                        data.unit_id === String(serviceUnit?.id)
                      ? String(goodsUnit.id)
                      : data.unit_id,
        }));
    };

    const addBarcode = () => {
        const value = newBarcode.trim();

        if (value && !form.data.barcodes.includes(value)) {
            form.setData('barcodes', [...form.data.barcodes, value]);
        }

        setNewBarcode('');
    };

    const uploadImage = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];

        if (file && product) {
            router.post(
                products.images.store.url(product.id),
                { image: file },
                { forceFormData: true, preserveScroll: true },
            );
        }

        event.target.value = '';
    };

    return (
        <>
            <Head
                title={editing ? `Editar ${product.name}` : 'Nuevo producto'}
            />
            <form
                onSubmit={submit}
                className="flex flex-1 flex-col gap-6 p-4 md:p-6"
            >
                <PageHeader
                    title={editing ? product.name : 'Nuevo producto'}
                    description={
                        editing
                            ? `Código ${product.code}`
                            : 'Los precios se registran con IGV incluido, como se emiten en el comprobante.'
                    }
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={products.index()}>Volver</Link>
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && (
                                    <LoaderCircle className="size-4 animate-spin" />
                                )}
                                {editing ? 'Guardar cambios' : 'Crear producto'}
                            </Button>
                        </>
                    }
                />

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>Datos generales</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <RadioGroup
                                    value={form.data.type}
                                    onValueChange={(value) =>
                                        setType(value as 'bien' | 'servicio')
                                    }
                                    className="flex gap-6"
                                    aria-label="Tipo"
                                >
                                    <label className="flex items-center gap-2 text-sm">
                                        <RadioGroupItem value="bien" /> Bien
                                        (producto físico)
                                    </label>
                                    <label className="flex items-center gap-2 text-sm">
                                        <RadioGroupItem value="servicio" />{' '}
                                        Servicio
                                    </label>
                                </RadioGroup>
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="grid gap-2">
                                        <Label htmlFor="code">
                                            Código interno
                                        </Label>
                                        <Input
                                            id="code"
                                            value={form.data.code}
                                            onChange={(e) =>
                                                form.setData(
                                                    'code',
                                                    e.target.value.toUpperCase(),
                                                )
                                            }
                                            required
                                            className="font-mono"
                                        />
                                        <InputError
                                            message={form.errors.code}
                                        />
                                    </div>
                                    <div className="grid gap-2 sm:col-span-2">
                                        <Label htmlFor="name">Nombre</Label>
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
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="description">
                                        Descripción{' '}
                                        <span className="font-normal text-muted-foreground">
                                            (opcional)
                                        </span>
                                    </Label>
                                    <Textarea
                                        id="description"
                                        rows={2}
                                        value={form.data.description}
                                        onChange={(e) =>
                                            form.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.description}
                                    />
                                </div>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="category_id">
                                            Categoría
                                        </Label>
                                        <Select
                                            value={form.data.category_id}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'category_id',
                                                    value,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="category_id"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NONE}>
                                                    Sin categoría
                                                </SelectItem>
                                                {categories.map((c) => (
                                                    <SelectItem
                                                        key={c.id}
                                                        value={String(c.id)}
                                                    >
                                                        {c.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={form.errors.category_id}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="unit_id">
                                            Unidad de medida (SUNAT)
                                        </Label>
                                        <Select
                                            value={form.data.unit_id}
                                            onValueChange={(value) =>
                                                form.setData('unit_id', value)
                                            }
                                        >
                                            <SelectTrigger
                                                id="unit_id"
                                                className="w-full"
                                            >
                                                <SelectValue placeholder="Elige la unidad" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {units.map((u) => (
                                                    <SelectItem
                                                        key={u.id}
                                                        value={String(u.id)}
                                                    >
                                                        {u.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={form.errors.unit_id}
                                        />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Precios</CardTitle>
                                <CardDescription>
                                    Con IGV incluido. El sistema separa el valor
                                    y el IGV al vender.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="grid gap-2">
                                        <Label htmlFor="sale_price">
                                            Precio de venta
                                        </Label>
                                        <Input
                                            id="sale_price"
                                            type="number"
                                            step="0.01"
                                            min={0}
                                            value={form.data.sale_price}
                                            onChange={(e) =>
                                                form.setData(
                                                    'sale_price',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                            className="tabular-nums"
                                        />
                                        <InputError
                                            message={form.errors.sale_price}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="purchase_price">
                                            Precio de compra
                                        </Label>
                                        <Input
                                            id="purchase_price"
                                            type="number"
                                            step="0.01"
                                            min={0}
                                            value={form.data.purchase_price}
                                            onChange={(e) =>
                                                form.setData(
                                                    'purchase_price',
                                                    e.target.value,
                                                )
                                            }
                                            className="tabular-nums"
                                        />
                                        <InputError
                                            message={form.errors.purchase_price}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="min_price">
                                            Precio mínimo
                                        </Label>
                                        <Input
                                            id="min_price"
                                            type="number"
                                            step="0.01"
                                            min={0}
                                            value={form.data.min_price}
                                            onChange={(e) =>
                                                form.setData(
                                                    'min_price',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Sin límite"
                                            className="tabular-nums"
                                        />
                                        <InputError
                                            message={form.errors.min_price}
                                        />
                                    </div>
                                </div>
                                {salePrice > 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        {taxed && igvRate > 0
                                            ? `Valor sin IGV aprox.: ${formatMoney(salePrice / (1 + igvRate / 100))} (IGV ${igvRate} % de tu empresa).`
                                            : 'Sin IGV por la afectación o el régimen de la empresa.'}
                                        {margin !== null &&
                                            ` Margen sobre el precio de venta: ${margin.toFixed(1)} %.`}
                                    </p>
                                )}

                                {priceLists.length > 0 && (
                                    <div className="space-y-2">
                                        <Label>Precios por lista</Label>
                                        {form.data.prices.map((row, index) => (
                                            <div
                                                key={index}
                                                className="grid grid-cols-[1fr_9rem_auto] gap-2"
                                            >
                                                <Select
                                                    value={row.price_list_id}
                                                    onValueChange={(value) =>
                                                        form.setData(
                                                            'prices',
                                                            form.data.prices.map(
                                                                (p, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...p,
                                                                              price_list_id:
                                                                                  value,
                                                                          }
                                                                        : p,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger
                                                        className="w-full"
                                                        aria-label="Lista de precios"
                                                    >
                                                        <SelectValue placeholder="Lista" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {priceLists.map((l) => (
                                                            <SelectItem
                                                                key={l.id}
                                                                value={String(
                                                                    l.id,
                                                                )}
                                                            >
                                                                {l.name}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    min={0}
                                                    aria-label="Precio de la lista"
                                                    value={row.price}
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'prices',
                                                            form.data.prices.map(
                                                                (p, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...p,
                                                                              price: e
                                                                                  .target
                                                                                  .value,
                                                                          }
                                                                        : p,
                                                            ),
                                                        )
                                                    }
                                                    className="tabular-nums"
                                                />
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Quitar precio"
                                                    onClick={() =>
                                                        form.setData(
                                                            'prices',
                                                            form.data.prices.filter(
                                                                (_, i) =>
                                                                    i !== index,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                                <InputError
                                                    className="col-span-3"
                                                    message={
                                                        errors[
                                                            `prices.${index}.price`
                                                        ] ??
                                                        errors[
                                                            `prices.${index}.price_list_id`
                                                        ]
                                                    }
                                                />
                                            </div>
                                        ))}
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                form.data.prices.length >=
                                                priceLists.length
                                            }
                                            onClick={() =>
                                                form.setData('prices', [
                                                    ...form.data.prices,
                                                    {
                                                        price_list_id: '',
                                                        price: form.data
                                                            .sale_price,
                                                    },
                                                ])
                                            }
                                        >
                                            <Plus /> Agregar precio por lista
                                        </Button>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Datos tributarios</CardTitle>
                                <CardDescription>
                                    Se usan al emitir el comprobante
                                    electrónico.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="igv_affectation">
                                        Afectación del IGV
                                    </Label>
                                    <Select
                                        value={form.data.igv_affectation}
                                        onValueChange={(value) =>
                                            form.setData(
                                                'igv_affectation',
                                                value,
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            id="igv_affectation"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {igvAffectations.map((a) => (
                                                <SelectItem
                                                    key={a.value}
                                                    value={a.value}
                                                >
                                                    {a.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={form.errors.igv_affectation}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="sunat_product_code">
                                        Código de producto SUNAT{' '}
                                        <span className="font-normal text-muted-foreground">
                                            (opcional)
                                        </span>
                                    </Label>
                                    <SunatCodeCombobox
                                        id="sunat_product_code"
                                        value={form.data.sunat_product_code}
                                        onChange={(code) =>
                                            form.setData(
                                                'sunat_product_code',
                                                code,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.sunat_product_code}
                                    />
                                </div>
                                <label className="flex items-center gap-2 text-sm sm:col-span-2">
                                    <Checkbox
                                        checked={form.data.icbper_applies}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'icbper_applies',
                                                checked === true,
                                            )
                                        }
                                    />
                                    Es una bolsa plástica afecta al ICBPER
                                </label>
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Inventario</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={
                                            form.data.type === 'bien' &&
                                            form.data.tracks_stock
                                        }
                                        disabled={form.data.type === 'servicio'}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'tracks_stock',
                                                checked === true,
                                            )
                                        }
                                    />
                                    Controlar stock de este producto
                                </label>
                                <p className="text-xs text-muted-foreground">
                                    El stock por almacén y el kardex se
                                    gestionan en el módulo de inventario.
                                </p>
                                <InputError
                                    message={form.errors.tracks_stock}
                                />
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Códigos de barras</CardTitle>
                                <CardDescription>
                                    Para el lector del punto de venta.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <div className="flex gap-2">
                                    <Input
                                        value={newBarcode}
                                        onChange={(e) =>
                                            setNewBarcode(e.target.value)
                                        }
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                e.preventDefault();
                                                addBarcode();
                                            }
                                        }}
                                        placeholder="Escanea o escribe"
                                        aria-label="Nuevo código de barras"
                                        className="font-mono"
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={addBarcode}
                                    >
                                        Agregar
                                    </Button>
                                </div>
                                <ul className="flex flex-wrap gap-2">
                                    {form.data.barcodes.map(
                                        (barcode, index) => (
                                            <li
                                                key={barcode}
                                                className="flex items-center gap-1 rounded-md border px-2 py-1 font-mono text-xs"
                                            >
                                                {barcode}
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        form.setData(
                                                            'barcodes',
                                                            form.data.barcodes.filter(
                                                                (b) =>
                                                                    b !==
                                                                    barcode,
                                                            ),
                                                        )
                                                    }
                                                    aria-label={`Quitar ${barcode}`}
                                                >
                                                    <X className="size-3" />
                                                </button>
                                                <InputError
                                                    message={
                                                        errors[
                                                            `barcodes.${index}`
                                                        ]
                                                    }
                                                />
                                            </li>
                                        ),
                                    )}
                                </ul>
                                {Object.keys(errors)
                                    .filter((k) => k.startsWith('barcodes.'))
                                    .map((k) => (
                                        <InputError
                                            key={k}
                                            message={errors[k]}
                                        />
                                    ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Imágenes</CardTitle>
                                <CardDescription>
                                    {editing
                                        ? `Opcional. Hasta ${maxImages}; la marcada con estrella es la principal.`
                                        : 'Opcional. JPG, PNG o WebP de hasta 2 MB; luego puedes agregar más.'}
                                </CardDescription>
                            </CardHeader>
                            {!product && (
                                <CardContent className="space-y-3">
                                    {preview ? (
                                        <div className="relative mx-auto aspect-square w-full max-w-56 overflow-hidden rounded-lg bg-muted">
                                            <img
                                                src={preview}
                                                alt="Vista previa"
                                                className="size-full object-cover"
                                            />
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                size="icon"
                                                className="absolute top-2 right-2 size-7 rounded-full"
                                                aria-label="Quitar imagen"
                                                onClick={() => {
                                                    form.setData('image', null);
                                                    setPreview(null);
                                                }}
                                            >
                                                <X />
                                            </Button>
                                        </div>
                                    ) : (
                                        <label className="flex aspect-[4/3] w-full cursor-pointer flex-col items-center justify-center gap-2 rounded-lg bg-muted/50 text-sm text-muted-foreground transition-colors hover:bg-muted">
                                            <ImagePlus className="size-6 text-primary" />
                                            Elegir imagen (opcional)
                                            <input
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp"
                                                className="sr-only"
                                                onChange={pickNewImage}
                                            />
                                        </label>
                                    )}
                                    <InputError message={errors.image} />
                                </CardContent>
                            )}
                            {product && (
                                <CardContent className="space-y-3">
                                    <div className="grid grid-cols-3 gap-2">
                                        {product.images.map((image) => (
                                            <div
                                                key={image.id}
                                                className="group relative aspect-square overflow-hidden rounded-md border"
                                            >
                                                <img
                                                    src={image.url}
                                                    alt=""
                                                    className="size-full object-cover"
                                                />
                                                <div className="absolute inset-x-0 bottom-0 flex justify-between bg-background/80 p-1 opacity-100 transition sm:opacity-0 sm:group-hover:opacity-100">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.post(
                                                                products.images.primary.url(
                                                                    [
                                                                        product.id,
                                                                        image.id,
                                                                    ],
                                                                ),
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                        aria-label="Marcar como principal"
                                                    >
                                                        <Star
                                                            className={
                                                                image.is_primary
                                                                    ? 'size-4 fill-warning text-warning'
                                                                    : 'size-4'
                                                            }
                                                        />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.delete(
                                                                products.images.destroy.url(
                                                                    [
                                                                        product.id,
                                                                        image.id,
                                                                    ],
                                                                ),
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                        aria-label="Eliminar imagen"
                                                    >
                                                        <Trash2 className="size-4 text-destructive" />
                                                    </button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                    {product.images.length < maxImages && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="w-full"
                                            asChild
                                        >
                                            <label className="cursor-pointer">
                                                <ImagePlus /> Agregar imagen
                                                <input
                                                    type="file"
                                                    accept="image/jpeg,image/png,image/webp"
                                                    className="sr-only"
                                                    onChange={uploadImage}
                                                />
                                            </label>
                                        </Button>
                                    )}
                                    <InputError message={errors.image} />
                                </CardContent>
                            )}
                        </Card>

                        {product && (
                            <AlertDialog>
                                <AlertDialogTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="w-full text-destructive"
                                    >
                                        <Trash2 /> Eliminar producto
                                    </Button>
                                </AlertDialogTrigger>
                                <AlertDialogContent>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>
                                            ¿Eliminar «{product.name}»?
                                        </AlertDialogTitle>
                                        <AlertDialogDescription>
                                            Dejará de aparecer en el sistema. Su
                                            código ({product.code}) queda
                                            reservado y no se podrá reutilizar.
                                            Si solo quieres dejar de venderlo,
                                            desactívalo.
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
                                                    products.destroy.url(
                                                        product.id,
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

ProductFormPage.layout = {
    breadcrumbs: [{ title: 'Productos', href: products.index() }],
};
