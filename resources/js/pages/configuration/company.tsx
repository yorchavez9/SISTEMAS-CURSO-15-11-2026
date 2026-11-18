import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, RefreshCw } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/dates';
import configuration from '@/routes/configuration';
import type { CompanyProfile, CompanyTaxSettings } from '@/types';

type Props = {
    profile: CompanyProfile;
    settings: CompanyTaxSettings;
    hasIntegration: boolean;
};

const regimes = [
    { value: 'general', label: 'Régimen General' },
    { value: 'rer', label: 'Régimen Especial (RER)' },
    { value: 'mype', label: 'Régimen MYPE Tributario' },
    { value: 'rus', label: 'Nuevo RUS (solo boletas)' },
];

function Field({
    label,
    value,
}: {
    label: string;
    value: string | null | undefined;
}) {
    return (
        <div className="space-y-0.5">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm">
                {value || <span className="text-muted-foreground">—</span>}
            </dd>
        </div>
    );
}

export default function CompanyPage({
    profile,
    settings,
    hasIntegration,
}: Props) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        business_name: profile.business_name,
        trade_name: profile.trade_name ?? '',
        fiscal_address: profile.fiscal_address ?? '',
        ubigeo: profile.ubigeo ?? '',
        department: profile.department ?? '',
        province: profile.province ?? '',
        district: profile.district ?? '',
        phones: profile.phones.join(', '),
        emails: profile.emails.join(', '),
        thanks_message: profile.thanks_message ?? '',
        sunat_environment: settings.sunat_environment,
        confirm_environment: false,
        tax_regime: settings.tax_regime,
        nrus_category: settings.nrus_category ?? '',
        igv_rate_override: settings.igv_rate_override
            ? String(Number(settings.igv_rate_override))
            : '',
        gre_client_id: '',
        gre_client_secret: '',
    });
    const regimeChanged = form.data.tax_regime !== settings.tax_regime;
    const toProduction =
        form.data.sunat_environment === 'production' &&
        settings.sunat_environment !== 'production';
    const errors = form.errors as Record<string, string>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(configuration.company.update.url(), {
            preserveScroll: true,
            // Las credenciales GRE nunca se quedan en el formulario.
            onFinish: () => form.reset('gre_client_id', 'gre_client_secret'),
            onSuccess: () => setOpen(false),
        });
    };

    const text = (
        key: Exclude<keyof typeof form.data, 'confirm_environment'>,
    ) => ({
        id: key,
        value: form.data[key],
        onChange: (e: { target: { value: string } }) =>
            form.setData(key, e.target.value),
    });

    return (
        <>
            <Head title="Datos de la empresa" />
            {!hasIntegration && (
                <Alert className="mb-6">
                    <AlertTitle>Primero conecta la API</AlertTitle>
                    <AlertDescription>
                        Los cambios se guardan en la API SUNAT.{' '}
                        <Link
                            href={configuration.integration.edit()}
                            className="underline"
                        >
                            Configura las credenciales
                        </Link>
                        .
                    </AlertDescription>
                </Alert>
            )}

            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>{profile.business_name}</CardTitle>
                            <CardDescription>
                                RUC {profile.ruc}
                                {profile.api_synced_at &&
                                    ` · sincronizado ${formatDateTime(profile.api_synced_at)}`}
                            </CardDescription>
                        </div>
                        <Can permission="settings.company.manage">
                            <div className="flex gap-2">
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={configuration.sync.index()}>
                                        <RefreshCw />
                                        Sincronizar
                                    </Link>
                                </Button>
                                <Button
                                    size="sm"
                                    onClick={() => setOpen(true)}
                                    disabled={!hasIntegration}
                                >
                                    <Pencil />
                                    Editar
                                </Button>
                            </div>
                        </Can>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Nombre comercial"
                                value={profile.trade_name}
                            />
                            <Field
                                label="Dirección fiscal"
                                value={profile.fiscal_address}
                            />
                            <Field
                                label="Ubicación"
                                value={[
                                    profile.district,
                                    profile.province,
                                    profile.department,
                                ]
                                    .filter(Boolean)
                                    .join(', ')}
                            />
                            <Field label="Ubigeo" value={profile.ubigeo} />
                            <Field
                                label="Mensaje de agradecimiento"
                                value={profile.thanks_message}
                            />
                            <Field
                                label="Teléfonos"
                                value={profile.phones.join(', ')}
                            />
                            <Field
                                label="Correos"
                                value={profile.emails.join(', ')}
                            />
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Datos tributarios</CardTitle>
                        <CardDescription>
                            La tasa de IGV la define la API según el régimen; el
                            sistema la usa en todos los cálculos.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-4">
                            <Field
                                label="Régimen"
                                value={settings.tax_regime_label}
                            />
                            {settings.tax_regime === 'rus' && (
                                <Field
                                    label="Categoría Nuevo RUS"
                                    value={settings.nrus_category}
                                />
                            )}
                            <Field
                                label="Tasa de IGV vigente"
                                value={`${Number(settings.igv_rate)} %${settings.igv_rate_override ? ' (forzada)' : ''}`}
                            />
                            <Field
                                label="Entorno SUNAT"
                                value={
                                    settings.sunat_environment === 'production'
                                        ? 'Producción'
                                        : 'Beta (pruebas)'
                                }
                            />
                        </dl>
                    </CardContent>
                </Card>
            </div>

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <form
                        onSubmit={submit}
                        className="flex min-h-full flex-col"
                    >
                        <SheetHeader>
                            <SheetTitle>Editar datos de la empresa</SheetTitle>
                            <SheetDescription>
                                Se envían a la API (PUT /empresa) y luego se
                                actualizan en el sistema.
                            </SheetDescription>
                        </SheetHeader>
                        <div className="grid flex-1 gap-4 px-4">
                            <div className="grid gap-2">
                                <Label htmlFor="ruc">RUC</Label>
                                <Input
                                    id="ruc"
                                    value={profile.ruc}
                                    readOnly
                                    disabled
                                    className="tabular-nums"
                                />
                                <p className="text-xs text-muted-foreground">
                                    El RUC identifica a la empresa y a su cuenta
                                    en la API: no se cambia. Para otro RUC, crea
                                    otra empresa.
                                </p>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="business_name">
                                    Razón social
                                </Label>
                                <Input
                                    {...text('business_name')}
                                    required
                                    className="uppercase"
                                />
                                <InputError message={errors.business_name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="trade_name">
                                    Nombre comercial
                                </Label>
                                <Input {...text('trade_name')} />
                                <InputError message={form.errors.trade_name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="fiscal_address">
                                    Dirección fiscal
                                </Label>
                                <Input {...text('fiscal_address')} required />
                                <InputError
                                    message={form.errors.fiscal_address}
                                />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="ubigeo">Ubigeo</Label>
                                    <Input
                                        {...text('ubigeo')}
                                        inputMode="numeric"
                                        maxLength={6}
                                        required
                                        className="tabular-nums"
                                    />
                                    <InputError message={form.errors.ubigeo} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="department">
                                        Departamento
                                    </Label>
                                    <Input {...text('department')} required />
                                    <InputError
                                        message={form.errors.department}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="province">Provincia</Label>
                                    <Input {...text('province')} required />
                                    <InputError
                                        message={form.errors.province}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="district">Distrito</Label>
                                    <Input {...text('district')} required />
                                    <InputError
                                        message={form.errors.district}
                                    />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="phones">Teléfonos</Label>
                                <Textarea
                                    {...text('phones')}
                                    rows={2}
                                    placeholder="Separados por coma"
                                />
                                <InputError message={form.errors.phones} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="emails">Correos</Label>
                                <Textarea
                                    {...text('emails')}
                                    rows={2}
                                    placeholder="Separados por coma"
                                />
                                <InputError message={form.errors.emails} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="thanks_message">
                                    Mensaje de agradecimiento
                                </Label>
                                <Input
                                    {...text('thanks_message')}
                                    maxLength={255}
                                    placeholder="Gracias por su compra"
                                />
                                <p className="text-xs text-muted-foreground">
                                    Se imprime en los comprobantes que genera la
                                    API.
                                </p>
                                <InputError message={errors.thanks_message} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="sunat_environment">
                                    Entorno SUNAT
                                </Label>
                                <Select
                                    value={form.data.sunat_environment}
                                    onValueChange={(value) =>
                                        form.setData('sunat_environment', value)
                                    }
                                >
                                    <SelectTrigger id="sunat_environment">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="beta">
                                            Beta (pruebas, sin valor legal)
                                        </SelectItem>
                                        <SelectItem value="production">
                                            Producción
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errors.sunat_environment}
                                />
                            </div>
                            {toProduction && (
                                <Alert variant="destructive">
                                    <AlertTitle>Paso a producción</AlertTitle>
                                    <AlertDescription className="space-y-2">
                                        <p>
                                            Desde ahora los comprobantes se
                                            envían a SUNAT con valor legal y
                                            tributario. Verifica antes el
                                            certificado digital y las series.
                                        </p>
                                        <label className="flex items-center gap-2 text-foreground">
                                            <Checkbox
                                                checked={
                                                    form.data
                                                        .confirm_environment
                                                }
                                                onCheckedChange={(checked) =>
                                                    form.setData(
                                                        'confirm_environment',
                                                        checked === true,
                                                    )
                                                }
                                            />
                                            Entiendo y quiero pasar a producción
                                        </label>
                                        <InputError
                                            message={errors.confirm_environment}
                                        />
                                    </AlertDescription>
                                </Alert>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="tax_regime">
                                    Régimen tributario
                                </Label>
                                <Select
                                    value={form.data.tax_regime}
                                    onValueChange={(value) =>
                                        form.setData('tax_regime', value)
                                    }
                                >
                                    <SelectTrigger id="tax_regime">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {regimes.map((regime) => (
                                            <SelectItem
                                                key={regime.value}
                                                value={regime.value}
                                            >
                                                {regime.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.tax_regime} />
                            </div>
                            {form.data.tax_regime === 'rus' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="nrus_category">
                                        Categoría Nuevo RUS
                                    </Label>
                                    <Select
                                        value={form.data.nrus_category}
                                        onValueChange={(value) =>
                                            form.setData('nrus_category', value)
                                        }
                                    >
                                        <SelectTrigger id="nrus_category">
                                            <SelectValue placeholder="Elige la categoría" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="1">
                                                Categoría 1
                                            </SelectItem>
                                            <SelectItem value="2">
                                                Categoría 2
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={form.errors.nrus_category}
                                    />
                                </div>
                            )}
                            {regimeChanged && (
                                <Alert>
                                    <AlertTitle>Cambio de régimen</AlertTitle>
                                    <AlertDescription>
                                        Cambia la tasa de IGV de las ventas
                                        nuevas.
                                        {form.data.tax_regime === 'rus' &&
                                            ' En Nuevo RUS solo se emiten boletas, sin IGV.'}{' '}
                                        Confírmalo con tu contador antes de
                                        guardar.
                                    </AlertDescription>
                                </Alert>
                            )}
                            <details className="rounded-lg bg-muted/40 p-3">
                                <summary className="cursor-pointer text-sm font-medium">
                                    Opciones avanzadas
                                </summary>
                                <div className="mt-4 grid gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="igv_rate_override">
                                            Tasa de IGV forzada (%)
                                        </Label>
                                        <Input
                                            {...text('igv_rate_override')}
                                            inputMode="decimal"
                                            placeholder="Vacío = la del régimen"
                                            className="tabular-nums"
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Ignora el régimen y fuerza la tasa
                                            (p. ej. 10.5 para restaurantes y
                                            hoteles, Ley 31556). Solo para casos
                                            especiales.
                                        </p>
                                        <InputError
                                            message={errors.igv_rate_override}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="gre_client_id">
                                            Credenciales GRE (guías de remisión)
                                        </Label>
                                        <Input
                                            {...text('gre_client_id')}
                                            placeholder="client_id"
                                            autoComplete="off"
                                        />
                                        <Input
                                            {...text('gre_client_secret')}
                                            type="password"
                                            placeholder="client_secret"
                                            autoComplete="new-password"
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Las del portal de SUNAT para la API
                                            de guías. Se envían a la API y no se
                                            guardan en este sistema. Déjalas
                                            vacías para no cambiarlas.
                                        </p>
                                        <InputError
                                            message={errors.gre_client_id}
                                        />
                                        <InputError
                                            message={errors.gre_client_secret}
                                        />
                                    </div>
                                </div>
                            </details>
                            <InputError message={errors.api} />
                        </div>
                        <SheetFooter className="flex-row justify-end border-t">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && (
                                    <LoaderCircle className="size-4 animate-spin" />
                                )}
                                Guardar en la API
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </>
    );
}
