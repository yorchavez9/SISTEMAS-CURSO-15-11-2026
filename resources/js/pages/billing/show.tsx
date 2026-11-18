import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Ban,
    Download,
    FileMinus,
    FilePlus,
    PencilLine,
    Trash2,
    FileCode2,
    FileText,
    RefreshCw,
    SearchCheck,
    FileDown,
    Send,
    Undo2,
    Zap,
} from 'lucide-react';
import { useState } from 'react';
import { ElectronicStatusBadge } from '@/components/billing/electronic-status-badge';
import { VoidDialog } from '@/components/billing/void-dialog';
import type { VoidPlan } from '@/components/billing/void-dialog';
import { Money } from '@/components/shared/money';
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
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/dates';
import { formatQuantity } from '@/lib/quantity';
import { cn } from '@/lib/utils';
import billing from '@/routes/billing';
import sales from '@/routes/sales';

type DocumentDetail = {
    id: number;
    type: string;
    type_label: string;
    number: string;
    issue_date: string;
    due_date: string | null;
    currency: string;
    operation_type: string;
    payment_condition: string;
    customer: {
        doc_type: string;
        doc_number: string;
        name: string;
        address: string | null;
    };
    establishment: string | null;
    totals: Record<
        | 'op_gravadas'
        | 'op_exoneradas'
        | 'op_inafectas'
        | 'op_exportacion'
        | 'igv'
        | 'icbper'
        | 'total_discount'
        | 'total',
        string
    >;
    api_total: string | null;
    totals_mismatch: boolean;
    status: string;
    status_label: string;
    sunat_status: string | null;
    sunat_code: string | null;
    sunat_description: string | null;
    sunat_notes: string[];
    last_error: string | null;
    send_mode: string;
    api_id: number | null;
    attempts: number;
    status_checks: number;
    next_check_at: string | null;
    accepted_at: string | null;
    sale: { id: number; code: string } | null;
    related: { id: number; number: string; type_label: string } | null;
    reason: { code: string; description: string | null } | null;
    refund: {
        mode: string;
        status: string | null;
        amount: string | null;
    } | null;
    guide: {
        reason: string;
        reason_label: string | null;
        mode: string;
        transfer_date: string;
        delivery_to_carrier_date: string | null;
        weight: string;
        packages: number | null;
        start: string;
        end: string;
        carrier: {
            num_doc: string;
            razon_social: string;
            nro_mtc?: string | null;
        } | null;
        vehicle: { placa: string; secundarios: string[] } | null;
        drivers: {
            tipo: string;
            num_doc: string;
            nombres: string;
            apellidos: string;
            licencia: string;
        }[];
        m1l: boolean;
        source: { type: string; id: number; label: string } | null;
    } | null;
    notes: {
        id: number;
        number: string;
        type_label: string;
        reason: string | null;
        total: string;
        status: string;
        status_label: string;
    }[];
    items: {
        line: number;
        code: string;
        description: string;
        unit: string;
        quantity: string;
        unit_price: string;
        discount: string;
        base: string;
        igv: string;
        total: string;
        igv_affectation: string;
    }[];
    installments: { number: number; amount: string; due_date: string }[];
    files: { id: number; kind: string; size: number; downloaded_at: string }[];
    logs: {
        id: number;
        event: string;
        level: string;
        message: string;
        user: string | null;
        created_at: string | null;
    }[];
};

const fileLabel = (kind: string): string =>
    kind === 'xml'
        ? 'XML'
        : kind === 'cdr'
          ? 'CDR'
          : `PDF ${kind.replace('pdf_', '').replace('ticket-', 'ticket ')}`;

const sendModeLabel: Record<string, string> = {
    automatico: 'Envío automático',
    manual: 'Envío manual',
    resumen: 'Por resumen diario',
};

export default function DocumentShow({
    document: doc,
    pdfFormats,
    paymentMethods,
    voidPlan,
    lastVerification,
    voidReasonMinLength,
    can,
}: {
    document: DocumentDetail;
    pdfFormats: { value: string; label: string }[];
    paymentMethods: { id: number; name: string }[];
    voidPlan: VoidPlan | null;
    lastVerification: {
        status: string | null;
        status_label: string;
        message: string | null;
        created_at: string | null;
    } | null;
    voidReasonMinLength: number;
    can: {
        issue: boolean;
        refresh: boolean;
        send: boolean;
        release: boolean;
        download: boolean;
        credit_note: boolean;
        debit_note: boolean;
        refund: boolean;
        correct: boolean;
        delete_receipt: boolean;
        verify: boolean;
        recover_cdr: boolean;
    };
}) {
    const [pdfFormat, setPdfFormat] = useState(pdfFormats[0]?.value ?? 'a4');
    const [voiding, setVoiding] = useState(
        () =>
            typeof window !== 'undefined' &&
            window.location.hash === '#anular' &&
            voidPlan !== null &&
            voidPlan.route !== 'no_disponible',
    );
    const [refundMethod, setRefundMethod] = useState(
        paymentMethods[0] ? String(paymentMethods[0].id) : '',
    );
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });
    const t = doc.totals;

    return (
        <>
            <Head title={`${doc.type_label} ${doc.number}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`${doc.type_label} ${doc.number}`}
                    description={`${doc.customer.name} · ${doc.issue_date.split('-').reverse().join('/')} · ${sendModeLabel[doc.send_mode] ?? doc.send_mode}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={billing.index()}>Volver</Link>
                            </Button>
                            {can.refresh && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        post(billing.refresh.url(doc.id))
                                    }
                                >
                                    <RefreshCw /> Consultar estado
                                </Button>
                            )}
                            {can.send && (
                                <Button
                                    onClick={() =>
                                        post(billing.send.url(doc.id))
                                    }
                                >
                                    <Send /> Enviar a SUNAT
                                </Button>
                            )}
                            {can.release && (
                                <AlertDialog>
                                    <AlertDialogTrigger asChild>
                                        <Button variant="outline">
                                            <Undo2 /> No se registró: reintentar
                                        </Button>
                                    </AlertDialogTrigger>
                                    <AlertDialogContent>
                                        <AlertDialogHeader>
                                            <AlertDialogTitle>
                                                ¿Confirmas que la API no
                                                registró este comprobante?
                                            </AlertDialogTitle>
                                            <AlertDialogDescription>
                                                La última llamada no tuvo una
                                                respuesta confiable. Verifica en
                                                el panel de la API que no exista
                                                un comprobante para esta venta;
                                                si existe y lo reintentas, se
                                                duplicará.
                                            </AlertDialogDescription>
                                        </AlertDialogHeader>
                                        <AlertDialogFooter>
                                            <AlertDialogCancel>
                                                Cancelar
                                            </AlertDialogCancel>
                                            <AlertDialogAction
                                                onClick={() =>
                                                    post(
                                                        billing.release.url(
                                                            doc.id,
                                                        ),
                                                    )
                                                }
                                            >
                                                Sí, dejarlo listo para emitir
                                            </AlertDialogAction>
                                        </AlertDialogFooter>
                                    </AlertDialogContent>
                                </AlertDialog>
                            )}
                            {can.verify && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        post(billing.verify.own.url(doc.id))
                                    }
                                >
                                    <SearchCheck /> Verificar en SUNAT
                                </Button>
                            )}
                            {can.recover_cdr && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        post(billing.cdr.url(doc.id))
                                    }
                                >
                                    <FileDown /> Recuperar CDR
                                </Button>
                            )}
                            {can.correct && (
                                <Button asChild>
                                    <Link href={billing.correct.edit(doc.id)}>
                                        <PencilLine /> Corregir
                                    </Link>
                                </Button>
                            )}
                            {can.delete_receipt && (
                                <AlertDialog>
                                    <AlertDialogTrigger asChild>
                                        <Button variant="outline">
                                            <Trash2 /> Eliminar boleta
                                        </Button>
                                    </AlertDialogTrigger>
                                    <AlertDialogContent>
                                        <AlertDialogHeader>
                                            <AlertDialogTitle>
                                                ¿Eliminar la boleta {doc.number}{' '}
                                                en la API?
                                            </AlertDialogTitle>
                                            <AlertDialogDescription>
                                                SUNAT no la aceptó, así que se
                                                puede eliminar. Quedará anulada
                                                en el sistema y luego podrás
                                                anular la venta (stock y caja).
                                            </AlertDialogDescription>
                                        </AlertDialogHeader>
                                        <AlertDialogFooter>
                                            <AlertDialogCancel>
                                                Cancelar
                                            </AlertDialogCancel>
                                            <AlertDialogAction
                                                onClick={() =>
                                                    router.delete(
                                                        billing.destroy.url(
                                                            doc.id,
                                                        ),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                Eliminar
                                            </AlertDialogAction>
                                        </AlertDialogFooter>
                                    </AlertDialogContent>
                                </AlertDialog>
                            )}
                            {voidPlan && voidPlan.route !== 'no_disponible' && (
                                <Button
                                    variant="outline"
                                    onClick={() => setVoiding(true)}
                                >
                                    <Ban /> Anular
                                </Button>
                            )}
                            {can.credit_note && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={billing.notes.create({
                                            document: doc.id,
                                            kind: 'credito',
                                        })}
                                    >
                                        <FileMinus /> Nota de crédito
                                    </Link>
                                </Button>
                            )}
                            {can.debit_note && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={billing.notes.create({
                                            document: doc.id,
                                            kind: 'debito',
                                        })}
                                    >
                                        <FilePlus /> Nota de débito
                                    </Link>
                                </Button>
                            )}
                            {can.issue && (
                                <Button
                                    onClick={() =>
                                        post(billing.issue.url(doc.id))
                                    }
                                >
                                    <Zap />{' '}
                                    {doc.attempts > 0
                                        ? 'Reintentar emisión'
                                        : 'Emitir'}
                                </Button>
                            )}
                        </>
                    }
                />

                {(doc.status === 'rechazado' ||
                    doc.status === 'error_validacion') && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>
                            {doc.status === 'rechazado'
                                ? `Rechazado por SUNAT${doc.sunat_code ? ` (${doc.sunat_code})` : ''}`
                                : 'La API rechazó los datos'}
                        </AlertTitle>
                        <AlertDescription>
                            {doc.sunat_description ?? doc.last_error}
                        </AlertDescription>
                    </Alert>
                )}
                {(doc.status === 'incierto' ||
                    doc.status === 'requiere_revision') && (
                    <Alert>
                        <AlertTriangle />
                        <AlertTitle>{doc.status_label}</AlertTitle>
                        <AlertDescription>
                            {doc.last_error ??
                                'Se agotaron las consultas automáticas.'}{' '}
                            Verifica el comprobante en la API antes de
                            reintentar.
                        </AlertDescription>
                    </Alert>
                )}
                {lastVerification && (
                    <Alert>
                        <SearchCheck />
                        <AlertTitle>
                            Verificación en SUNAT:{' '}
                            {lastVerification.status_label}
                        </AlertTitle>
                        <AlertDescription>
                            {formatDateTime(lastVerification.created_at)}
                            {lastVerification.message &&
                                ` · ${lastVerification.message}`}
                        </AlertDescription>
                    </Alert>
                )}
                {doc.totals_mismatch && (
                    <Alert>
                        <AlertTriangle />
                        <AlertTitle>Total distinto al de la API</AlertTitle>
                        <AlertDescription>
                            Local: S/ {t.total} · API: S/ {doc.api_total}. Para
                            el cliente vale el comprobante aceptado.
                        </AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardContent className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-1">
                            <div className="text-muted-foreground">Estado</div>
                            <div className="flex flex-wrap gap-2">
                                <ElectronicStatusBadge
                                    status={doc.status}
                                    label={doc.status_label}
                                />
                                {doc.sunat_status && (
                                    <Badge
                                        variant="outline"
                                        className="font-normal"
                                    >
                                        SUNAT: {doc.sunat_status}
                                    </Badge>
                                )}
                            </div>
                            {doc.next_check_at && (
                                <div className="text-xs text-muted-foreground">
                                    Próxima consulta:{' '}
                                    {formatDateTime(doc.next_check_at)}
                                </div>
                            )}
                        </div>
                        <div className="space-y-1">
                            <div className="text-muted-foreground">Cliente</div>
                            <div className="font-medium">
                                {doc.customer.name}
                            </div>
                            <div className="text-muted-foreground">
                                {doc.customer.doc_number}
                                {doc.customer.address &&
                                    ` · ${doc.customer.address}`}
                            </div>
                        </div>
                        <div className="space-y-1">
                            <div className="text-muted-foreground">
                                {doc.related ? 'Documento afectado' : 'Venta'}
                            </div>
                            {doc.related && (
                                <Link
                                    href={billing.show(doc.related.id)}
                                    className="font-mono hover:underline"
                                >
                                    {doc.related.type_label}{' '}
                                    {doc.related.number}
                                </Link>
                            )}
                            {doc.reason && (
                                <div className="text-muted-foreground">
                                    Motivo {doc.reason.code}:{' '}
                                    {doc.reason.description}
                                </div>
                            )}
                            {doc.related ? null : doc.sale ? (
                                <Link
                                    href={sales.show(doc.sale.id)}
                                    className="font-mono hover:underline"
                                >
                                    {doc.sale.code}
                                </Link>
                            ) : (
                                '—'
                            )}
                            <div className="text-muted-foreground">
                                {doc.establishment}
                            </div>
                        </div>
                        <div className="space-y-1">
                            <div className="text-muted-foreground">API</div>
                            <div>
                                {doc.api_id
                                    ? `ID ${doc.api_id}`
                                    : 'Sin registrar'}{' '}
                                · {doc.attempts} intento(s)
                            </div>
                            {doc.accepted_at && (
                                <div className="text-muted-foreground">
                                    Aceptado {formatDateTime(doc.accepted_at)}
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-10">#</TableHead>
                                <TableHead>Descripción</TableHead>
                                <TableHead className="text-right">
                                    Cant.
                                </TableHead>
                                <TableHead className="text-right">
                                    P. unit.
                                </TableHead>
                                <TableHead className="text-right">
                                    Desc.
                                </TableHead>
                                <TableHead className="text-right">
                                    Valor venta
                                </TableHead>
                                <TableHead className="text-right">
                                    IGV
                                </TableHead>
                                <TableHead className="text-right">
                                    Total
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {doc.items.map((i) => (
                                <TableRow key={i.line}>
                                    <TableCell className="text-muted-foreground">
                                        {i.line}
                                    </TableCell>
                                    <TableCell>
                                        <div className="font-medium">
                                            {i.description}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            <span className="font-mono">
                                                {i.code}
                                            </span>{' '}
                                            · {i.unit} · Afect.{' '}
                                            {i.igv_affectation}
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {formatQuantity(i.quantity)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Money amount={i.unit_price} />
                                    </TableCell>
                                    <TableCell className="text-right text-muted-foreground">
                                        {Number(i.discount) > 0 ? (
                                            <Money amount={i.discount} />
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Money amount={i.base} />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Money amount={i.igv} />
                                    </TableCell>
                                    <TableCell className="text-right font-medium">
                                        <Money amount={i.total} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
                    <div className="space-y-6">
                        {doc.guide && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Traslado
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-3 text-sm sm:grid-cols-2">
                                    <div>
                                        <div className="text-muted-foreground">
                                            Motivo
                                        </div>
                                        {doc.guide.reason} ·{' '}
                                        {doc.guide.reason_label}
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">
                                            Modalidad
                                        </div>
                                        {doc.guide.mode === '01'
                                            ? 'Transporte público'
                                            : 'Transporte privado'}
                                        {doc.guide.m1l &&
                                            ' · vehículo menor M1/L'}
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">
                                            Fecha de traslado
                                        </div>
                                        {doc.guide.transfer_date
                                            .split('-')
                                            .reverse()
                                            .join('/')}
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">
                                            Carga
                                        </div>
                                        {doc.guide.weight}
                                        {doc.guide.packages
                                            ? ` · ${doc.guide.packages} bultos`
                                            : ''}
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">
                                            Partida
                                        </div>
                                        {doc.guide.start}
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">
                                            Llegada
                                        </div>
                                        {doc.guide.end}
                                    </div>
                                    {doc.guide.carrier && (
                                        <div className="sm:col-span-2">
                                            <div className="text-muted-foreground">
                                                Transportista
                                            </div>
                                            {doc.guide.carrier.razon_social} ·
                                            RUC {doc.guide.carrier.num_doc}
                                            {doc.guide.carrier.nro_mtc &&
                                                ` · MTC ${doc.guide.carrier.nro_mtc}`}
                                        </div>
                                    )}
                                    {doc.guide.vehicle && (
                                        <div>
                                            <div className="text-muted-foreground">
                                                Vehículo
                                            </div>
                                            {[
                                                doc.guide.vehicle.placa,
                                                ...doc.guide.vehicle
                                                    .secundarios,
                                            ].join(' · ')}
                                        </div>
                                    )}
                                    {doc.guide.drivers.length > 0 && (
                                        <div>
                                            <div className="text-muted-foreground">
                                                Conductores
                                            </div>
                                            {doc.guide.drivers.map((d) => (
                                                <div key={d.num_doc}>
                                                    {d.nombres} {d.apellidos} ·
                                                    Lic. {d.licencia}
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                    {doc.guide.source && (
                                        <div className="text-muted-foreground sm:col-span-2">
                                            Origen: {doc.guide.source.type}{' '}
                                            {doc.guide.source.label}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Archivos
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                {!can.download && (
                                    <p className="text-muted-foreground">
                                        Disponibles cuando la API registre el
                                        comprobante.
                                    </p>
                                )}
                                {can.download && (
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={billing.download.url({
                                                    document: doc.id,
                                                    kind: 'xml',
                                                })}
                                            >
                                                <FileCode2 /> XML
                                            </a>
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={billing.download.url({
                                                    document: doc.id,
                                                    kind: 'cdr',
                                                })}
                                            >
                                                <Download /> CDR
                                            </a>
                                        </Button>
                                        <Select
                                            value={pdfFormat}
                                            onValueChange={setPdfFormat}
                                        >
                                            <SelectTrigger
                                                className="h-8 w-36"
                                                aria-label="Formato del PDF"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {pdfFormats.map((f) => (
                                                    <SelectItem
                                                        key={f.value}
                                                        value={f.value}
                                                    >
                                                        {f.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <Button size="sm" asChild>
                                            <a
                                                href={billing.download.url({
                                                    document: doc.id,
                                                    kind: `pdf_${pdfFormat}`,
                                                })}
                                            >
                                                <FileText /> PDF
                                            </a>
                                        </Button>
                                    </div>
                                )}
                                {doc.files.length > 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Guardados:{' '}
                                        {doc.files
                                            .map(
                                                (f) =>
                                                    `${fileLabel(f.kind)} (${Math.max(1, Math.round(f.size / 1024))} KB)`,
                                            )
                                            .join(' · ')}
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Bitácora
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ol className="space-y-3 border-l pl-4">
                                    {doc.logs.map((l) => (
                                        <li
                                            key={l.id}
                                            className="relative text-sm"
                                        >
                                            <span
                                                className={cn(
                                                    'absolute top-1.5 -left-[1.31rem] size-2 rounded-full',
                                                    l.level === 'error'
                                                        ? 'bg-destructive'
                                                        : l.level === 'warning'
                                                          ? 'bg-warning'
                                                          : 'bg-muted-foreground',
                                                )}
                                            />
                                            <div>{l.message}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {formatDateTime(l.created_at)} ·{' '}
                                                {l.event}
                                                {l.user && ` · ${l.user}`}
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        {doc.refund && doc.refund.status && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Devolución de dinero
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-3 text-sm">
                                    {doc.refund.status === 'pendiente' ? (
                                        <p>
                                            Pendiente de pagar al cliente:{' '}
                                            <Money
                                                amount={doc.refund.amount}
                                                className="font-semibold"
                                            />
                                        </p>
                                    ) : doc.refund.status === 'pagado' ? (
                                        <p>
                                            Pagada:{' '}
                                            <Money amount={doc.refund.amount} />
                                        </p>
                                    ) : (
                                        <p className="text-muted-foreground">
                                            Sin devolución de dinero (se redujo
                                            la deuda o no aplica).
                                        </p>
                                    )}
                                    {can.refund && (
                                        <div className="flex gap-2">
                                            <Select
                                                value={refundMethod}
                                                onValueChange={setRefundMethod}
                                            >
                                                <SelectTrigger
                                                    className="flex-1"
                                                    aria-label="Medio de devolución"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {paymentMethods.map((m) => (
                                                        <SelectItem
                                                            key={m.id}
                                                            value={String(m.id)}
                                                        >
                                                            {m.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <Button
                                                type="button"
                                                onClick={() =>
                                                    router.post(
                                                        billing.notes.refund.url(
                                                            doc.id,
                                                        ),
                                                        {
                                                            payment_method_id:
                                                                refundMethod,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                Pagar devolución
                                            </Button>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                        {doc.notes.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Notas emitidas
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="divide-y text-sm">
                                    {doc.notes.map((n) => (
                                        <div
                                            key={n.id}
                                            className="flex items-start justify-between gap-2 py-2"
                                        >
                                            <div>
                                                <Link
                                                    href={billing.show(n.id)}
                                                    className="font-mono hover:underline"
                                                >
                                                    {n.number}
                                                </Link>
                                                <div className="text-xs text-muted-foreground">
                                                    {n.type_label} · {n.reason}
                                                </div>
                                                <ElectronicStatusBadge
                                                    status={n.status}
                                                    label={n.status_label}
                                                />
                                            </div>
                                            <Money amount={n.total} />
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}
                        <Card>
                            <CardContent className="space-y-2 text-sm">
                                <Row
                                    label="Op. gravadas"
                                    value={t.op_gravadas}
                                />
                                {Number(t.op_exoneradas) > 0 && (
                                    <Row
                                        label="Op. exoneradas"
                                        value={t.op_exoneradas}
                                    />
                                )}
                                {Number(t.op_inafectas) > 0 && (
                                    <Row
                                        label="Op. inafectas"
                                        value={t.op_inafectas}
                                    />
                                )}
                                {Number(t.op_exportacion) > 0 && (
                                    <Row
                                        label="Exportación"
                                        value={t.op_exportacion}
                                    />
                                )}
                                <Row label="IGV" value={t.igv} />
                                {Number(t.icbper) > 0 && (
                                    <Row label="ICBPER" value={t.icbper} />
                                )}
                                {Number(t.total_discount) > 0 && (
                                    <Row
                                        label="Descuentos incluidos"
                                        value={t.total_discount}
                                    />
                                )}
                                <div className="flex items-baseline justify-between border-t pt-2">
                                    <span className="font-medium">Total</span>
                                    <Money
                                        amount={t.total}
                                        className="text-2xl font-semibold"
                                    />
                                </div>
                            </CardContent>
                        </Card>
                        {doc.installments.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Cuotas
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-1 text-sm">
                                    {doc.installments.map((q) => (
                                        <div
                                            key={q.number}
                                            className="flex justify-between"
                                        >
                                            <span className="text-muted-foreground">
                                                N.º {q.number} ·{' '}
                                                {q.due_date
                                                    .split('-')
                                                    .reverse()
                                                    .join('/')}
                                            </span>
                                            <Money amount={q.amount} />
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}
                        {doc.sunat_notes.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Observaciones de SUNAT
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <ul className="list-disc space-y-1 pl-4 text-sm">
                                        {doc.sunat_notes.map((n) => (
                                            <li key={n}>{n}</li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
            {voiding && voidPlan && (
                <VoidDialog
                    documentId={doc.id}
                    number={doc.number}
                    plan={voidPlan}
                    minLength={voidReasonMinLength}
                    onClose={() => setVoiding(false)}
                />
            )}
        </>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between">
            <span className="text-muted-foreground">{label}</span>
            <Money amount={value} />
        </div>
    );
}

DocumentShow.layout = {
    breadcrumbs: [{ title: 'Comprobantes', href: billing.index() }],
};
