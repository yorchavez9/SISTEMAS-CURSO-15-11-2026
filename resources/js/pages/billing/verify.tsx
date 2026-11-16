import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, SearchCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import type { StatusTone } from '@/components/shared/status-badge';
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

type HistoryRow = {
    id: number;
    own: boolean;
    document_id: number | null;
    reference: string;
    issue_date: string;
    total: string;
    status: string | null;
    status_label: string;
    message: string | null;
    user: string | null;
    created_at: string | null;
};

const tone = (status: string | null): StatusTone =>
    status === 'aceptado' || status === 'autorizado'
        ? 'success'
        : status === 'anulado' ||
            status === 'no_existe' ||
            status === 'no_autorizado'
          ? 'danger'
          : 'warning';

/**
 * Verificación de comprobantes en SUNAT (consultar-cpe), p. ej. la factura
 * de un proveedor antes de pagarla.
 */
export default function VerifyPage({
    history,
    result,
}: {
    history: HistoryRow[];
    result: {
        status: string | null;
        status_label: string;
        message: string | null;
    } | null;
}) {
    const form = useForm({
        issuer_ruc: '',
        document_type: '01',
        series: '',
        number: '',
        issue_date: '',
        total: '',
    });
    const errors = form.errors as Record<string, string>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(billing.verify.external.url(), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Verificar comprobantes" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Verificar comprobantes en SUNAT"
                    description="Consulta si un comprobante (propio o de un proveedor) existe y está aceptado en SUNAT."
                />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Datos del comprobante
                        </CardTitle>
                        <CardDescription>
                            Tal como figuran en el comprobante impreso o el PDF.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-3 lg:grid-cols-6"
                        >
                            <div className="grid gap-2 lg:col-span-2">
                                <Label htmlFor="v-ruc">RUC del emisor</Label>
                                <Input
                                    id="v-ruc"
                                    inputMode="numeric"
                                    maxLength={11}
                                    value={form.data.issuer_ruc}
                                    onChange={(e) =>
                                        form.setData(
                                            'issuer_ruc',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.issuer_ruc} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="v-type">Tipo</Label>
                                <Select
                                    value={form.data.document_type}
                                    onValueChange={(v) =>
                                        form.setData('document_type', v)
                                    }
                                >
                                    <SelectTrigger
                                        id="v-type"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="01">
                                            Factura
                                        </SelectItem>
                                        <SelectItem value="03">
                                            Boleta
                                        </SelectItem>
                                        <SelectItem value="07">
                                            Nota de crédito
                                        </SelectItem>
                                        <SelectItem value="08">
                                            Nota de débito
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="v-series">Serie</Label>
                                <Input
                                    id="v-series"
                                    maxLength={4}
                                    className="uppercase"
                                    value={form.data.series}
                                    onChange={(e) =>
                                        form.setData(
                                            'series',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                />
                                <InputError message={errors.series} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="v-number">Número</Label>
                                <Input
                                    id="v-number"
                                    inputMode="numeric"
                                    value={form.data.number}
                                    onChange={(e) =>
                                        form.setData('number', e.target.value)
                                    }
                                />
                                <InputError message={errors.number} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="v-date">Fecha de emisión</Label>
                                <Input
                                    id="v-date"
                                    type="date"
                                    value={form.data.issue_date}
                                    onChange={(e) =>
                                        form.setData(
                                            'issue_date',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.issue_date} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="v-total">Importe total</Label>
                                <Input
                                    id="v-total"
                                    inputMode="decimal"
                                    className="text-right tabular-nums"
                                    value={form.data.total}
                                    onChange={(e) =>
                                        form.setData('total', e.target.value)
                                    }
                                />
                                <InputError message={errors.total} />
                            </div>
                            <div className="flex items-end md:col-span-3 lg:col-span-5">
                                <InputError message={errors.document} />
                            </div>
                            <div className="flex items-end justify-end">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing ? (
                                        <LoaderCircle className="animate-spin" />
                                    ) : (
                                        <SearchCheck />
                                    )}
                                    Verificar
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {result && (
                    <Alert
                        variant={
                            tone(result.status) === 'success'
                                ? 'default'
                                : 'destructive'
                        }
                    >
                        <SearchCheck />
                        <AlertTitle>
                            Resultado: {result.status_label}
                        </AlertTitle>
                        {result.message && (
                            <AlertDescription>
                                {result.message}
                            </AlertDescription>
                        )}
                    </Alert>
                )}

                <div className="overflow-x-auto rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Comprobante</TableHead>
                                <TableHead>Emisión</TableHead>
                                <TableHead className="text-right">
                                    Total
                                </TableHead>
                                <TableHead>Resultado</TableHead>
                                <TableHead>Consultado</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {history.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Aún no hay verificaciones.
                                    </TableCell>
                                </TableRow>
                            )}
                            {history.map((h) => (
                                <TableRow key={h.id}>
                                    <TableCell className="font-mono text-sm">
                                        {h.document_id ? (
                                            <Link
                                                href={billing.show(
                                                    h.document_id,
                                                )}
                                                className="hover:underline"
                                            >
                                                {h.reference}
                                            </Link>
                                        ) : (
                                            h.reference
                                        )}
                                        <div className="font-sans text-xs text-muted-foreground">
                                            {h.own ? 'Propio' : 'De tercero'}
                                        </div>
                                    </TableCell>
                                    <TableCell className="tabular-nums">
                                        {h.issue_date
                                            .split('-')
                                            .reverse()
                                            .join('/')}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Money amount={h.total} />
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge tone={tone(h.status)}>
                                            {h.status_label}
                                        </StatusBadge>
                                        {h.message && (
                                            <div className="text-xs text-muted-foreground">
                                                {h.message}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {formatDateTime(h.created_at)}
                                        <div className="text-xs text-muted-foreground">
                                            {h.user}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>
        </>
    );
}

VerifyPage.layout = {
    breadcrumbs: [
        { title: 'Verificar comprobantes', href: billing.verify.index() },
    ],
};
