import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, LoaderCircle, PlugZap, RefreshCw } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { StatusBadge } from '@/components/shared/status-badge';
import type { StatusTone } from '@/components/shared/status-badge';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { WebhookCard } from '@/components/configuration/webhook-card';
import { useCan } from '@/hooks/use-can';
import { formatDateTime, formatRelative } from '@/lib/dates';
import configuration from '@/routes/configuration';
import type {
    ConnectionLog,
    ConnectionTestResult,
    IntegrationInfo,
} from '@/types';

type Props = {
    integration: IntegrationInfo | null;
    baseUrls: { value: string; label: string }[];
    defaultBaseUrl: string;
    connectionLogs: ConnectionLog[];
    testResult: ConnectionTestResult | null;
    webhookUrl: string | null;
};

const statusTone: Record<IntegrationInfo['status'], StatusTone> = {
    sin_validar: 'neutral',
    conectada: 'success',
    credenciales_invalidas: 'danger',
    error_conexion: 'warning',
};

const kindLabel: Record<string, string> = {
    validacion: 'Validación',
    prueba: 'Prueba',
    rotacion: 'Regeneración',
};

export default function IntegrationPage({
    integration,
    baseUrls,
    defaultBaseUrl,
    connectionLogs,
    testResult,
    webhookUrl,
}: Props) {
    const { can } = useCan();
    const canManage = can('settings.integration.manage');
    const [testing, setTesting] = useState(false);
    const [regenerating, setRegenerating] = useState(false);
    const form = useForm({
        base_url: integration?.base_url ?? defaultBaseUrl,
        api_key: '',
        api_secret: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(configuration.integration.update.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset('api_key', 'api_secret'),
        });
    };

    const runTest = () =>
        router.post(
            configuration.integration.test.url(),
            {},
            {
                preserveScroll: true,
                onStart: () => setTesting(true),
                onFinish: () => setTesting(false),
            },
        );

    const regenerate = () =>
        router.post(
            configuration.integration.regenerate.url(),
            {},
            {
                preserveScroll: true,
                onStart: () => setRegenerating(true),
                onFinish: () => setRegenerating(false),
            },
        );

    return (
        <>
            <Head title="Integración API" />
            <div className="grid gap-6 lg:grid-cols-5">
                <Card className="lg:col-span-3">
                    <form onSubmit={submit}>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <KeyRound className="size-4" aria-hidden />
                                Credenciales de la API SUNAT
                            </CardTitle>
                            <CardDescription>
                                Se validan contra la API antes de guardarse y,
                                al guardarlas, la empresa se actualiza con los
                                datos de esa cuenta (RUC, razón social, régimen,
                                sucursales y series). El API SECRET se guarda
                                cifrado y nunca vuelve a mostrarse.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="base_url">
                                    URL base de la API
                                </Label>
                                <Input
                                    id="base_url"
                                    type="url"
                                    inputMode="url"
                                    autoComplete="off"
                                    spellCheck={false}
                                    list="base-url-suggestions"
                                    placeholder="https://api.ejemplo.com/api/v1"
                                    value={form.data.base_url}
                                    onChange={(e) =>
                                        form.setData('base_url', e.target.value)
                                    }
                                    disabled={!canManage}
                                    aria-invalid={!!form.errors.base_url}
                                    className="font-mono text-sm"
                                />
                                <datalist id="base-url-suggestions">
                                    {baseUrls.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </datalist>
                                <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                    <span>
                                        Escribe la URL de tu proveedor (solo
                                        HTTPS). Sugerencias:
                                    </span>
                                    {baseUrls.map((option) => (
                                        <button
                                            key={option.value}
                                            type="button"
                                            disabled={!canManage}
                                            onClick={() =>
                                                form.setData(
                                                    'base_url',
                                                    option.value,
                                                )
                                            }
                                            className="rounded-full bg-muted px-2 py-0.5 hover:bg-accent hover:text-accent-foreground disabled:opacity-50"
                                        >
                                            {option.label}
                                        </button>
                                    ))}
                                </div>
                                <InputError message={form.errors.base_url} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="api_key">API KEY</Label>
                                <Input
                                    id="api_key"
                                    value={form.data.api_key}
                                    onChange={(e) =>
                                        form.setData('api_key', e.target.value)
                                    }
                                    placeholder={
                                        integration
                                            ? `Actual: ••••${integration.api_key_last4} (escribe para reemplazarla)`
                                            : 'Tu X-Api-Key'
                                    }
                                    autoComplete="off"
                                    spellCheck={false}
                                    disabled={!canManage}
                                    required
                                />
                                <InputError message={form.errors.api_key} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="api_secret">API SECRET</Label>
                                <Input
                                    id="api_secret"
                                    type="password"
                                    value={form.data.api_secret}
                                    onChange={(e) =>
                                        form.setData(
                                            'api_secret',
                                            e.target.value,
                                        )
                                    }
                                    placeholder={
                                        integration?.has_secret
                                            ? 'Déjalo vacío para conservar el actual'
                                            : 'Tu X-Api-Secret'
                                    }
                                    autoComplete="new-password"
                                    disabled={!canManage}
                                    required={!integration?.has_secret}
                                />
                                <InputError message={form.errors.api_secret} />
                            </div>
                        </CardContent>
                        <Can permission="settings.integration.manage">
                            <CardFooter className="justify-end gap-2 border-t pt-6">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing && (
                                        <LoaderCircle className="size-4 animate-spin" />
                                    )}
                                    Validar y guardar
                                </Button>
                            </CardFooter>
                        </Can>
                    </form>
                </Card>

                <div className="space-y-6 lg:col-span-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Estado de la conexión</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {integration ? (
                                <>
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">
                                            Estado
                                        </span>
                                        <StatusBadge
                                            tone={
                                                statusTone[integration.status]
                                            }
                                        >
                                            {integration.status_label}
                                        </StatusBadge>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">
                                            Última validación
                                        </span>
                                        <span
                                            title={formatDateTime(
                                                integration.last_validated_at,
                                            )}
                                        >
                                            {integration.last_validated_at
                                                ? formatRelative(
                                                      integration.last_validated_at,
                                                  )
                                                : 'Nunca'}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">
                                            API KEY
                                        </span>
                                        <span className="font-mono">
                                            ••••{integration.api_key_last4}
                                        </span>
                                    </div>
                                    {integration.last_error_message && (
                                        <Alert variant="destructive">
                                            <AlertTitle>
                                                Último error
                                            </AlertTitle>
                                            <AlertDescription>
                                                {integration.last_error_message}
                                            </AlertDescription>
                                        </Alert>
                                    )}
                                </>
                            ) : (
                                <p className="text-muted-foreground">
                                    Aún no hay credenciales registradas.
                                </p>
                            )}

                            {testResult && (
                                <Alert
                                    variant={
                                        testResult.credentials
                                            ? 'default'
                                            : 'destructive'
                                    }
                                >
                                    <AlertTitle>
                                        Resultado de la prueba
                                    </AlertTitle>
                                    <AlertDescription>
                                        <ul className="mt-1 space-y-0.5">
                                            <li>
                                                API:{' '}
                                                {testResult.api
                                                    ? 'responde'
                                                    : 'sin respuesta'}
                                            </li>
                                            <li>
                                                Credenciales:{' '}
                                                {testResult.credentials
                                                    ? 'válidas'
                                                    : 'rechazadas'}
                                            </li>
                                            {testResult.sunat && (
                                                <li>
                                                    SUNAT:{' '}
                                                    {testResult.sunat
                                                        .disponible === false
                                                        ? 'no disponible'
                                                        : 'disponible'}
                                                </li>
                                            )}
                                        </ul>
                                    </AlertDescription>
                                </Alert>
                            )}
                        </CardContent>
                        {integration && (
                            <CardFooter className="flex-wrap gap-2 border-t pt-6">
                                <Can permission="settings.integration.manage">
                                    <Button
                                        variant="outline"
                                        onClick={runTest}
                                        disabled={testing}
                                    >
                                        {testing ? (
                                            <LoaderCircle className="size-4 animate-spin" />
                                        ) : (
                                            <PlugZap />
                                        )}
                                        Probar conexión
                                    </Button>
                                </Can>
                                <Can permission="settings.integration.rotate">
                                    <AlertDialog>
                                        <AlertDialogTrigger asChild>
                                            <Button
                                                variant="ghost"
                                                disabled={regenerating}
                                            >
                                                {regenerating ? (
                                                    <LoaderCircle className="size-4 animate-spin" />
                                                ) : (
                                                    <RefreshCw />
                                                )}
                                                Regenerar credenciales
                                            </Button>
                                        </AlertDialogTrigger>
                                        <AlertDialogContent>
                                            <AlertDialogHeader>
                                                <AlertDialogTitle>
                                                    ¿Regenerar las credenciales?
                                                </AlertDialogTitle>
                                                <AlertDialogDescription>
                                                    La API generará un nuevo API
                                                    KEY y API SECRET y los
                                                    actuales dejarán de
                                                    funcionar al instante. El
                                                    sistema guardará el par
                                                    nuevo automáticamente. Si
                                                    usas estas credenciales en
                                                    otro sistema, también
                                                    dejarán de funcionar allí.
                                                </AlertDialogDescription>
                                            </AlertDialogHeader>
                                            <AlertDialogFooter>
                                                <AlertDialogCancel>
                                                    Cancelar
                                                </AlertDialogCancel>
                                                <AlertDialogAction
                                                    onClick={regenerate}
                                                >
                                                    Regenerar
                                                </AlertDialogAction>
                                            </AlertDialogFooter>
                                        </AlertDialogContent>
                                    </AlertDialog>
                                </Can>
                            </CardFooter>
                        )}
                    </Card>
                </div>

                {integration?.webhook && (
                    <WebhookCard
                        webhook={integration.webhook}
                        freshUrl={webhookUrl}
                        canManage={canManage}
                    />
                )}

                <Card className="lg:col-span-5">
                    <CardHeader>
                        <CardTitle>Historial de conexión</CardTitle>
                        <CardDescription>
                            Últimas 10 validaciones y pruebas.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {connectionLogs.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Sin registros todavía.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Tipo</TableHead>
                                        <TableHead>Resultado</TableHead>
                                        <TableHead className="hidden md:table-cell">
                                            Detalle
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Duración
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {connectionLogs.map((log) => (
                                        <TableRow key={log.id}>
                                            <TableCell className="whitespace-nowrap tabular-nums">
                                                {formatDateTime(log.created_at)}
                                            </TableCell>
                                            <TableCell>
                                                {kindLabel[log.kind] ??
                                                    log.kind}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    tone={
                                                        log.result === 'ok'
                                                            ? 'success'
                                                            : 'danger'
                                                    }
                                                >
                                                    {log.result === 'ok'
                                                        ? 'Correcto'
                                                        : log.result.replaceAll(
                                                              '_',
                                                              ' ',
                                                          )}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="hidden max-w-sm truncate md:table-cell">
                                                {log.message}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {log.duration_ms !== null
                                                    ? `${log.duration_ms} ms`
                                                    : '—'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
