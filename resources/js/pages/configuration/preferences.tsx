import { Head, router, usePage } from '@inertiajs/react';
import { LoaderCircle, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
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
import { Switch } from '@/components/ui/switch';
import configuration from '@/routes/configuration';

type PreferenceValue = boolean | number | string | string[];

type Field = {
    key: string;
    label: string;
    help: string | null;
    type:
        | 'boolean'
        | 'integer'
        | 'decimal'
        | 'string'
        | 'select'
        | 'multiselect'
        | 'decimal_list';
    value: PreferenceValue;
    default: PreferenceValue;
    min: number | null;
    max: number | null;
    suffix: string | null;
    options: { value: string; label: string }[];
};

type Group = { key: string; label: string; fields: Field[] };

/** Valor editable en el formulario (las listas se editan como texto). */
type FormValue = boolean | string | string[];

const toForm = (field: Field, value: PreferenceValue): FormValue => {
    if (field.type === 'decimal_list' && Array.isArray(value)) {
        return value.map((v) => String(Number(v))).join(', ');
    }

    if (typeof value === 'number') {
        return String(value);
    }

    return value;
};

const toPayload = (field: Field, value: FormValue): PreferenceValue => {
    if (field.type === 'decimal_list' && typeof value === 'string') {
        return value
            .split(/[,;\s]+/)
            .map((v) => v.trim())
            .filter((v) => v !== '');
    }

    return value;
};

const same = (a: PreferenceValue, b: PreferenceValue): boolean =>
    JSON.stringify(a) === JSON.stringify(b);

/**
 * Preferencias de operación. La pantalla se genera a partir del catálogo
 * del backend (PreferenceCatalog): agregar una preferencia allí la muestra
 * aquí sin cambiar este archivo.
 */
export default function PreferencesPage({
    groups,
    canEdit,
}: {
    groups: Group[];
    canEdit: boolean;
}) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const fields = groups.flatMap((g) => g.fields);
    const [values, setValues] = useState<Record<string, FormValue>>(() =>
        Object.fromEntries(fields.map((f) => [f.key, toForm(f, f.value)])),
    );
    const [processing, setProcessing] = useState(false);

    const set = (key: string, value: FormValue) =>
        setValues((current) => ({ ...current, [key]: value }));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        router.put(
            configuration.preferences.update.url(),
            Object.fromEntries(
                fields.map((f) => [f.key, toPayload(f, values[f.key])]),
            ),
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    };

    const errorFor = (key: string): string | undefined =>
        errors[key] ??
        Object.entries(errors).find(([k]) => k.startsWith(`${key}.`))?.[1];

    return (
        <>
            <Head title="Preferencias" />
            <form onSubmit={submit} className="space-y-6">
                {groups.map((group) => (
                    <Card key={group.key}>
                        <CardHeader>
                            <CardTitle className="text-base">
                                {group.label}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="divide-y">
                            {group.fields.map((field) => (
                                <PreferenceField
                                    key={field.key}
                                    field={field}
                                    value={values[field.key]}
                                    onChange={(v) => set(field.key, v)}
                                    onReset={() =>
                                        set(
                                            field.key,
                                            toForm(field, field.default),
                                        )
                                    }
                                    isDefault={same(
                                        toPayload(field, values[field.key]),
                                        toPayload(
                                            field,
                                            toForm(field, field.default),
                                        ),
                                    )}
                                    disabled={!canEdit}
                                    error={errorFor(field.key)}
                                />
                            ))}
                        </CardContent>
                    </Card>
                ))}
                {canEdit && (
                    <div className="sticky bottom-0 flex justify-end border-t bg-background/95 py-3 backdrop-blur">
                        <Button type="submit" disabled={processing}>
                            {processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Guardar preferencias
                        </Button>
                    </div>
                )}
            </form>
        </>
    );
}

function PreferenceField({
    field,
    value,
    onChange,
    onReset,
    isDefault,
    disabled,
    error,
}: {
    field: Field;
    value: FormValue;
    onChange: (value: FormValue) => void;
    onReset: () => void;
    isDefault: boolean;
    disabled: boolean;
    error?: string;
}) {
    const id = `pref-${field.key}`;

    return (
        <div className="grid gap-3 py-4 first:pt-0 last:pb-0 md:grid-cols-[1fr_20rem] md:items-start">
            <div className="space-y-1">
                <Label htmlFor={id}>{field.label}</Label>
                {field.help && <CardDescription>{field.help}</CardDescription>}
                {!isDefault && !disabled && (
                    <button
                        type="button"
                        onClick={onReset}
                        className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                    >
                        <RotateCcw className="size-3" /> Restablecer valor
                        predeterminado
                    </button>
                )}
            </div>
            <div className="space-y-1">
                {field.type === 'boolean' && (
                    <Switch
                        id={id}
                        checked={value === true}
                        onCheckedChange={(v) => onChange(v)}
                        disabled={disabled}
                    />
                )}
                {(field.type === 'integer' ||
                    field.type === 'decimal' ||
                    field.type === 'string') && (
                    <div className="flex items-center gap-2">
                        <Input
                            id={id}
                            value={String(value)}
                            onChange={(e) => onChange(e.target.value)}
                            inputMode={
                                field.type === 'string' ? 'text' : 'decimal'
                            }
                            type={field.type === 'integer' ? 'number' : 'text'}
                            min={field.min ?? undefined}
                            max={field.max ?? undefined}
                            className={
                                field.type === 'string'
                                    ? 'uppercase'
                                    : 'text-right tabular-nums'
                            }
                            disabled={disabled}
                        />
                        {field.suffix && (
                            <span className="text-sm whitespace-nowrap text-muted-foreground">
                                {field.suffix}
                            </span>
                        )}
                    </div>
                )}
                {field.type === 'select' && (
                    <Select
                        value={String(value)}
                        onValueChange={onChange}
                        disabled={disabled}
                    >
                        <SelectTrigger id={id} className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {field.options.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
                {field.type === 'multiselect' && Array.isArray(value) && (
                    <div className="space-y-2">
                        {field.options.map((o) => (
                            <label
                                key={o.value}
                                className="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    checked={value.includes(o.value)}
                                    disabled={disabled}
                                    onCheckedChange={(checked) =>
                                        onChange(
                                            checked === true
                                                ? [...value, o.value]
                                                : value.filter(
                                                      (v) => v !== o.value,
                                                  ),
                                        )
                                    }
                                />
                                {o.label}
                            </label>
                        ))}
                    </div>
                )}
                {field.type === 'decimal_list' && (
                    <>
                        <Input
                            id={id}
                            value={String(value)}
                            onChange={(e) => onChange(e.target.value)}
                            disabled={disabled}
                        />
                        <p className="text-xs text-muted-foreground">
                            Separa los valores con comas.
                        </p>
                    </>
                )}
                <InputError message={error} />
            </div>
        </div>
    );
}
