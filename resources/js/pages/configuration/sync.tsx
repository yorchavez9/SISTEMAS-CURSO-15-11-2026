import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, LoaderCircle, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { EmptyState } from '@/components/shared/empty-state';
import { StatusBadge } from '@/components/shared/status-badge';
import type { StatusTone } from '@/components/shared/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/dates';
import configuration from '@/routes/configuration';
import type { SyncChange, SyncDetail, SyncLogRow } from '@/types';

type Props = {
    logs: SyncLogRow[];
    selected: SyncDetail | null;
    hasIntegration: boolean;
};

const scopes = [
    { value: 'todo', label: 'Todo' },
    { value: 'empresa', label: 'Empresa' },
    { value: 'sucursales', label: 'Sucursales' },
    { value: 'series', label: 'Series' },
];

const actionTone: Record<SyncChange['action'], StatusTone> = {
    importar: 'info',
    actualizar: 'warning',
    desactivar: 'danger',
};

const statusLabel: Record<string, { label: string; tone: StatusTone }> = {
    borrador: { label: 'Pendiente de revisión', tone: 'warning' },
    aplicado: { label: 'Aplicada', tone: 'success' },
    descartado: { label: 'Descartada', tone: 'neutral' },
    sin_cambios: { label: 'Sin diferencias', tone: 'success' },
    fallido: { label: 'Fallida', tone: 'danger' },
};

const fieldLabels: Record<string, string> = {
    business_name: 'Razón social',
    trade_name: 'Nombre comercial',
    fiscal_address: 'Dirección fiscal',
    ubigeo: 'Ubigeo',
    department: 'Departamento',
    province: 'Provincia',
    district: 'Distrito',
    phones: 'Teléfonos',
    emails: 'Correos',
    tax_regime: 'Régimen tributario',
    nrus_category: 'Categoría NRUS',
    igv_rate: 'Tasa de IGV',
    sunat_environment: 'Entorno SUNAT',
    name: 'Nombre',
    address: 'Dirección',
    is_main: 'Principal',
    phone: 'Teléfono',
    email: 'Correo',
    is_active: 'Activa',
    cod_local: 'Sucursal',
    last_number: 'Último correlativo',
    series: 'Serie',
    document_type: 'Tipo',
};

const hidden = new Set(['api_id']);

function show(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Sí' : 'No';
    }

    if (Array.isArray(value)) {
        return value.join(', ');
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return String(value as string | number);
}

function ChangeDetail({ change }: { change: SyncChange }) {
    const fields = Object.keys(change.remote_values).filter(
        (field) =>
            !hidden.has(field) &&
            (change.action !== 'actualizar' || field in change.local_values),
    );
    const compare = change.action !== 'importar';

    return (
        <dl className="grid gap-1.5 text-sm">
            {fields.map((field) => (
                <div
                    key={field}
                    className="grid gap-x-3 sm:grid-cols-[10rem_1fr]"
                >
                    <dt className="text-muted-foreground">
                        {fieldLabels[field] ?? field}
                    </dt>
                    <dd className="break-words">
                        {compare ? (
                            <>
                                <span className="text-muted-foreground line-through">
                                    {show(change.local_values[field])}
                                </span>
                                <ArrowRight
                                    className="mx-1.5 inline size-3.5"
                                    aria-label="cambia a"
                                />
                                <span className="font-medium">
                                    {show(change.remote_values[field])}
                                </span>
                            </>
                        ) : (
                            show(change.remote_values[field])
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * Diferencias de una sincronización. Va en su propio componente con `key`
 * por sincronización: así la selección se reinicia (todo marcado) cada vez
 * que llega una sincronización nueva, aunque Inertia conserve el estado de
 * la página.
 */
function SyncDiff({ selected }: { selected: SyncDetail }) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const pending = selected.status === 'borrador';
    const [checked, setChecked] = useState<number[]>(() =>
        selected.changes.map((change) => change.id),
    );
    const [applying, setApplying] = useState(false);

    const toggle = (id: number, value: boolean) =>
        setChecked(value ? [...checked, id] : checked.filter((c) => c !== id));

    const apply = () =>
        router.post(
            configuration.sync.apply.url(selected.id),
            { changes: checked },
            {
                preserveScroll: true,
                onStart: () => setApplying(true),
                onFinish: () => setApplying(false),
            },
        );

    return (
        <Card className="lg:col-span-3">
            <CardHeader>
                <CardTitle className="flex flex-wrap items-center gap-2">
                    Diferencias encontradas
                    <StatusBadge
                        tone={statusLabel[selected.status]?.tone ?? 'neutral'}
                    >
                        {statusLabel[selected.status]?.label ?? selected.status}
                    </StatusBadge>
                </CardTitle>
                <CardDescription>
                    {pending
                        ? 'Desmarca los cambios que no quieras aplicar. Los no marcados se ignoran.'
                        : 'Resultado de esta sincronización.'}
                </CardDescription>
            </CardHeader>
            <CardContent>
                {selected.changes.length === 0 ? (
                    <EmptyState
                        title="Sin diferencias"
                        description="Los datos del sistema coinciden con la API."
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {pending && <TableHead className="w-8" />}
                                <TableHead className="w-56">Elemento</TableHead>
                                <TableHead className="w-28">Acción</TableHead>
                                <TableHead>Detalle (sistema → API)</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {selected.changes.map((change) => (
                                <TableRow key={change.id}>
                                    {pending && (
                                        <TableCell className="align-top">
                                            <Checkbox
                                                checked={checked.includes(
                                                    change.id,
                                                )}
                                                onCheckedChange={(value) =>
                                                    toggle(
                                                        change.id,
                                                        value === true,
                                                    )
                                                }
                                                aria-label={
                                                    'Aplicar ' + change.label
                                                }
                                            />
                                        </TableCell>
                                    )}
                                    <TableCell className="align-top font-medium whitespace-normal">
                                        {change.label}
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <StatusBadge
                                            tone={actionTone[change.action]}
                                            className="capitalize"
                                        >
                                            {change.action}
                                        </StatusBadge>
                                        {!pending && (
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                {change.status === 'aplicado'
                                                    ? 'Aplicado'
                                                    : 'Omitido'}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="align-top whitespace-normal">
                                        <ChangeDetail change={change} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                <InputError message={errors.changes} className="mt-3" />
            </CardContent>
            {pending && (
                <CardFooter className="justify-end gap-2 border-t pt-6">
                    <Button
                        variant="outline"
                        onClick={() =>
                            router.post(
                                configuration.sync.discard.url(selected.id),
                            )
                        }
                    >
                        Descartar
                    </Button>
                    <Button onClick={apply} disabled={applying}>
                        {applying && (
                            <LoaderCircle className="size-4 animate-spin" />
                        )}
                        Aplicar {checked.length}{' '}
                        {checked.length === 1 ? 'cambio' : 'cambios'}
                    </Button>
                </CardFooter>
            )}
        </Card>
    );
}

export default function SyncPage({ logs, selected, hasIntegration }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [running, setRunning] = useState<string | null>(null);

    const preview = (scope: string) =>
        router.post(
            configuration.sync.preview.url(),
            { scope },
            {
                onStart: () => setRunning(scope),
                onFinish: () => setRunning(null),
            },
        );

    return (
        <>
            <Head title="Sincronización" />
            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>Consultar la API</CardTitle>
                        <CardDescription>
                            Se comparan los datos de la API con los del sistema.
                            Nada cambia hasta que confirmes.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {!hasIntegration ? (
                            <Alert>
                                <AlertTitle>Primero conecta la API</AlertTitle>
                                <AlertDescription>
                                    <Link
                                        href={configuration.integration.edit()}
                                        className="underline"
                                    >
                                        Configura las credenciales
                                    </Link>{' '}
                                    para poder sincronizar.
                                </AlertDescription>
                            </Alert>
                        ) : (
                            <Can
                                permission="settings.company.manage"
                                fallback={
                                    <p className="text-sm text-muted-foreground">
                                        No tienes permiso para sincronizar.
                                    </p>
                                }
                            >
                                <div className="flex flex-wrap gap-2">
                                    {scopes.map((scope) => (
                                        <Button
                                            key={scope.value}
                                            variant={
                                                scope.value === 'todo'
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() => preview(scope.value)}
                                            disabled={running !== null}
                                        >
                                            {running === scope.value ? (
                                                <LoaderCircle className="size-4 animate-spin" />
                                            ) : (
                                                <RefreshCw />
                                            )}
                                            {scope.label}
                                        </Button>
                                    ))}
                                </div>
                            </Can>
                        )}
                        <InputError message={errors.scope} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Historial</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {logs.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Aún no hay sincronizaciones.
                            </p>
                        ) : (
                            <ul className="max-h-64 divide-y overflow-y-auto">
                                {logs.map((log) => (
                                    <li key={log.id}>
                                        <Link
                                            href={configuration.sync.index({
                                                query: { log: log.id },
                                            })}
                                            preserveScroll
                                            className="flex items-center justify-between gap-3 py-2 text-sm hover:underline"
                                        >
                                            <span className="min-w-0">
                                                <span className="capitalize">
                                                    {log.scope}
                                                </span>
                                                <span className="block truncate text-xs text-muted-foreground">
                                                    {formatDateTime(
                                                        log.created_at,
                                                    )}
                                                </span>
                                            </span>
                                            <StatusBadge
                                                tone={
                                                    statusLabel[log.status]
                                                        ?.tone ?? 'neutral'
                                                }
                                            >
                                                {statusLabel[log.status]
                                                    ?.label ?? log.status}
                                            </StatusBadge>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                {selected && (
                    <SyncDiff
                        key={selected.id + '-' + selected.status}
                        selected={selected}
                    />
                )}
            </div>
        </>
    );
}
