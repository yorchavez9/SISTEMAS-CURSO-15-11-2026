import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    FileArchive,
    FileSpreadsheet,
    FileText,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { ExportsList } from '@/components/reports/exports-list';
import type { ReportExportRow } from '@/components/reports/exports-list';
import { JsonView } from '@/components/reports/json-view';
import type { Json } from '@/components/reports/json-view';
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
import configuration from '@/routes/configuration';
import reports from '@/routes/reports';

type CatalogItem = {
    key: string;
    title: string;
    description: string;
    files: string[];
    json: boolean;
    extra: string[];
};

type Input = {
    desde: string;
    hasta: string;
    tipos: string[];
    estado_sunat: string;
    cliente: string;
    documentos: string;
};

const ALL = '__todos__';
const fileLabel: Record<string, string> = {
    excel: 'Excel',
    pdf: 'PDF',
    zip: 'ZIP',
};

export default function FiscalReports({
    catalog,
    selected,
    input,
    types,
    sunatStatuses,
    zipDocuments,
    hasIntegration,
    result,
    error,
    canExport,
    exports,
}: {
    catalog: CatalogItem[];
    selected: string | null;
    input: Input;
    types: Record<string, string>;
    sunatStatuses: Record<string, string>;
    zipDocuments: Record<string, string>;
    hasIntegration: boolean;
    result: { data: Json; meta: Record<string, Json>; message: string } | null;
    error: string | null;
    canExport: boolean;
    exports: ReportExportRow[];
}) {
    const errors = usePage().props.errors as Record<string, string>;
    const [key, setKey] = useState(selected ?? catalog[0]?.key ?? '');
    const [values, setValues] = useState<Input>(input);
    const [busy, setBusy] = useState(false);
    const report = catalog.find((c) => c.key === key);
    const has = (name: string) => report?.extra.includes(name) ?? false;

    const params = () => ({
        reporte: key,
        desde: values.desde,
        hasta: values.hasta,
        ...(has('tipos') && values.tipos.length > 0
            ? { tipos: values.tipos }
            : {}),
        ...(has('estado_sunat') && values.estado_sunat
            ? { estado_sunat: values.estado_sunat }
            : {}),
        ...(has('client_num_doc') ? { cliente: values.cliente } : {}),
        ...(has('documentos') && values.documentos
            ? { documentos: values.documentos }
            : {}),
    });

    const consult = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            reports.fiscal.index.url(),
            { ...params(), consultar: 1 },
            { preserveScroll: true },
        );
    };

    const download = (format: string) => {
        setBusy(true);
        router.post(
            reports.fiscal.export.url(),
            { ...params(), format },
            {
                preserveScroll: true,
                onFinish: () => setBusy(false),
            },
        );
    };

    const toggleType = (code: string, on: boolean) =>
        setValues((v) => ({
            ...v,
            tipos: on ? [...v.tipos, code] : v.tipos.filter((t) => t !== code),
        }));

    return (
        <>
            <Head title="Reportes de la API" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Reportes fiscales de la API"
                    description="Generados por la API de facturación con los comprobantes que registró. Incluye el Registro de Ventas y el paquete contable."
                />

                {!hasIntegration && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Falta configurar la integración</AlertTitle>
                        <AlertDescription>
                            <span>
                                Estos reportes los entrega la API. Configura las
                                credenciales en{' '}
                                <Link
                                    href={configuration.integration.edit()}
                                    className="underline"
                                >
                                    Configuración › Integración
                                </Link>
                                .
                            </span>
                        </AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Reporte</CardTitle>
                        {report && (
                            <CardDescription>
                                {report.description}
                            </CardDescription>
                        )}
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={consult}
                            className="flex flex-wrap items-end gap-3"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="f-report">Reporte</Label>
                                <Select value={key} onValueChange={setKey}>
                                    <SelectTrigger
                                        id="f-report"
                                        className="w-64"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {catalog.map((c) => (
                                            <SelectItem
                                                key={c.key}
                                                value={c.key}
                                            >
                                                {c.title}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="f-from">Desde</Label>
                                <Input
                                    id="f-from"
                                    type="date"
                                    className="w-40"
                                    value={values.desde}
                                    onChange={(e) =>
                                        setValues({
                                            ...values,
                                            desde: e.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.desde} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="f-to">Hasta</Label>
                                <Input
                                    id="f-to"
                                    type="date"
                                    className="w-40"
                                    value={values.hasta}
                                    onChange={(e) =>
                                        setValues({
                                            ...values,
                                            hasta: e.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.hasta} />
                            </div>
                            {has('estado_sunat') && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="f-status">
                                        Estado SUNAT
                                    </Label>
                                    <Select
                                        value={values.estado_sunat || ALL}
                                        onValueChange={(v) =>
                                            setValues({
                                                ...values,
                                                estado_sunat:
                                                    v === ALL ? '' : v,
                                            })
                                        }
                                    >
                                        <SelectTrigger
                                            id="f-status"
                                            className="w-44"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={ALL}>
                                                Todos
                                            </SelectItem>
                                            {Object.entries(sunatStatuses).map(
                                                ([v, l]) => (
                                                    <SelectItem
                                                        key={v}
                                                        value={v}
                                                    >
                                                        {l}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                            {has('client_num_doc') && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="f-client">
                                        DNI o RUC del cliente
                                    </Label>
                                    <Input
                                        id="f-client"
                                        inputMode="numeric"
                                        maxLength={11}
                                        className="w-44"
                                        value={values.cliente}
                                        onChange={(e) =>
                                            setValues({
                                                ...values,
                                                cliente: e.target.value.replace(
                                                    /\D/g,
                                                    '',
                                                ),
                                            })
                                        }
                                    />
                                    <InputError message={errors.cliente} />
                                </div>
                            )}
                            {has('documentos') &&
                                Object.keys(zipDocuments).length > 0 && (
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="f-docs">
                                            Documentos
                                        </Label>
                                        <Select
                                            value={values.documentos || ALL}
                                            onValueChange={(v) =>
                                                setValues({
                                                    ...values,
                                                    documentos:
                                                        v === ALL ? '' : v,
                                                })
                                            }
                                        >
                                            <SelectTrigger
                                                id="f-docs"
                                                className="w-44"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={ALL}>
                                                    Sin filtro
                                                </SelectItem>
                                                {Object.entries(
                                                    zipDocuments,
                                                ).map(([v, l]) => (
                                                    <SelectItem
                                                        key={v}
                                                        value={v}
                                                    >
                                                        {l}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                )}
                            {has('tipos') && (
                                <fieldset className="flex flex-wrap items-center gap-3 text-sm">
                                    <legend className="sr-only">
                                        Tipos de comprobante
                                    </legend>
                                    {Object.entries(types).map(
                                        ([code, label]) => (
                                            <label
                                                key={code}
                                                className="flex h-9 items-center gap-2"
                                            >
                                                <Checkbox
                                                    checked={values.tipos.includes(
                                                        code,
                                                    )}
                                                    onCheckedChange={(c) =>
                                                        toggleType(
                                                            code,
                                                            c === true,
                                                        )
                                                    }
                                                />
                                                {label}
                                            </label>
                                        ),
                                    )}
                                </fieldset>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {report?.json && (
                                    <Button
                                        type="submit"
                                        disabled={!hasIntegration}
                                    >
                                        <Search /> Consultar
                                    </Button>
                                )}
                                {canExport &&
                                    report?.files.map((format) => (
                                        <Button
                                            key={format}
                                            type="button"
                                            variant="outline"
                                            disabled={!hasIntegration || busy}
                                            onClick={() => download(format)}
                                        >
                                            {format === 'zip' ? (
                                                <FileArchive />
                                            ) : format === 'pdf' ? (
                                                <FileText />
                                            ) : (
                                                <FileSpreadsheet />
                                            )}
                                            Descargar{' '}
                                            {fileLabel[format] ?? format}
                                        </Button>
                                    ))}
                            </div>
                        </form>
                        <InputError
                            message={errors.format ?? errors.reporte}
                            className="mt-2"
                        />
                        {has('tipos') && (
                            <p className="mt-2 text-xs text-muted-foreground">
                                Sin tipos marcados se incluyen los cuatro.
                            </p>
                        )}
                    </CardContent>
                </Card>

                {error && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>No se pudo consultar</AlertTitle>
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                {result && selected && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                {catalog.find((c) => c.key === selected)?.title}
                            </CardTitle>
                            <CardDescription>
                                {result.message || 'Respuesta de la API'} · del{' '}
                                {input.desde.split('-').reverse().join('/')} al{' '}
                                {input.hasta.split('-').reverse().join('/')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <JsonView value={result.data} />
                            {Object.keys(result.meta).length > 0 && (
                                <section className="space-y-2">
                                    <h3 className="text-sm font-medium text-muted-foreground">
                                        Resumen
                                    </h3>
                                    <JsonView value={result.meta} depth={1} />
                                </section>
                            )}
                        </CardContent>
                    </Card>
                )}

                {canExport && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Archivos pedidos a la API
                            </CardTitle>
                            <CardDescription>
                                Se descargan en segundo plano y quedan
                                disponibles unos días.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ExportsList exports={exports} showReport />
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

FiscalReports.layout = {
    breadcrumbs: [
        { title: 'Reportes', href: reports.index() },
        { title: 'Reportes de la API', href: reports.fiscal.index() },
    ],
};
