import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, RefreshCw, Send, Zap } from 'lucide-react';
import { ElectronicStatusBadge } from '@/components/billing/electronic-status-badge';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/dates';
import billing from '@/routes/billing';

type BatchDetail = {
    id: number;
    code: string;
    kind: string;
    kind_label: string;
    reference_date: string;
    api_id: number | null;
    ticket: string | null;
    send_mode: string;
    status: string;
    status_label: string;
    sunat_status: string | null;
    sunat_code: string | null;
    sunat_description: string | null;
    last_error: string | null;
    attempts: number;
    next_check_at: string | null;
    accepted_at: string | null;
    user: string | null;
    payload: Record<string, unknown>;
    items: {
        id: number;
        document_id: number;
        number: string;
        type_label: string;
        customer: string;
        total: string;
        reason: string | null;
        result: string;
        result_message: string | null;
    }[];
};

const resultTone = (result: string) =>
    result === 'aceptado'
        ? 'success'
        : result === 'rechazado'
          ? 'danger'
          : 'neutral';

export default function BatchShow({
    batch,
    can,
}: {
    batch: BatchDetail;
    can: { issue: boolean; refresh: boolean; send: boolean };
}) {
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });

    return (
        <>
            <Head title={batch.code} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={batch.code}
                    description={`${batch.kind_label} · comprobantes del ${batch.reference_date.split('-').reverse().join('/')}${batch.user ? ` · ${batch.user}` : ''}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={billing.batches.index()}>
                                    Volver
                                </Link>
                            </Button>
                            {can.refresh && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        post(
                                            billing.batches.refresh.url(
                                                batch.id,
                                            ),
                                        )
                                    }
                                >
                                    <RefreshCw /> Consultar ticket
                                </Button>
                            )}
                            {can.send && (
                                <Button
                                    onClick={() =>
                                        post(billing.batches.send.url(batch.id))
                                    }
                                >
                                    <Send /> Enviar a SUNAT
                                </Button>
                            )}
                            {can.issue && (
                                <Button
                                    onClick={() =>
                                        post(
                                            billing.batches.issue.url(batch.id),
                                        )
                                    }
                                >
                                    <Zap />{' '}
                                    {batch.attempts > 0
                                        ? 'Reintentar'
                                        : 'Enviar a la API'}
                                </Button>
                            )}
                        </>
                    }
                />

                {(batch.status === 'rechazado' ||
                    batch.status === 'error_validacion' ||
                    batch.status === 'incierto') && (
                    <Alert
                        variant={
                            batch.status === 'incierto'
                                ? 'default'
                                : 'destructive'
                        }
                    >
                        <AlertTriangle />
                        <AlertTitle>{batch.status_label}</AlertTitle>
                        <AlertDescription>
                            {batch.sunat_description ?? batch.last_error}
                        </AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardContent className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-1">
                            <div className="text-muted-foreground">Estado</div>
                            <ElectronicStatusBadge
                                status={batch.status}
                                label={batch.status_label}
                            />
                            {batch.next_check_at && (
                                <div className="text-xs text-muted-foreground">
                                    Próxima consulta:{' '}
                                    {formatDateTime(batch.next_check_at)}
                                </div>
                            )}
                        </div>
                        <div className="space-y-1">
                            <div className="text-muted-foreground">Ticket</div>
                            <div className="font-mono">
                                {batch.ticket ?? '—'}
                            </div>
                        </div>
                        <div className="space-y-1">
                            <div className="text-muted-foreground">SUNAT</div>
                            <div>
                                {batch.sunat_status ?? '—'}
                                {batch.sunat_code && ` (${batch.sunat_code})`}
                            </div>
                        </div>
                        <div className="space-y-1">
                            <div className="text-muted-foreground">API</div>
                            <div>
                                {batch.api_id
                                    ? `ID ${batch.api_id}`
                                    : 'Sin registrar'}{' '}
                                · {batch.attempts} intento(s)
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Comprobante</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Motivo</TableHead>
                                <TableHead className="text-right">
                                    Total
                                </TableHead>
                                <TableHead>Resultado</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {batch.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell>
                                        <Link
                                            href={billing.show(i.document_id)}
                                            className="font-mono hover:underline"
                                        >
                                            {i.number}
                                        </Link>
                                        <div className="text-xs text-muted-foreground">
                                            {i.type_label}
                                        </div>
                                    </TableCell>
                                    <TableCell>{i.customer}</TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {i.reason ?? '—'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Money amount={i.total} />
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            tone={resultTone(i.result)}
                                        >
                                            {i.result}
                                        </StatusBadge>
                                        {i.result_message && (
                                            <div className="text-xs text-muted-foreground">
                                                {i.result_message}
                                            </div>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Datos enviados a la API
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <pre className="overflow-x-auto rounded-md bg-muted p-3 text-xs">
                            {JSON.stringify(batch.payload, null, 2)}
                        </pre>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

BatchShow.layout = {
    breadcrumbs: [
        { title: 'Bajas y resúmenes', href: billing.batches.index() },
    ],
};
