import { Head, useForm } from '@inertiajs/react';
import { FileKey2, LoaderCircle, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { EmptyState } from '@/components/shared/empty-state';
import { StatusBadge } from '@/components/shared/status-badge';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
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
import type { CertificateRow } from '@/types';

export default function CertificatesPage({
    certificates,
}: {
    certificates: CertificateRow[];
}) {
    const form = useForm<{
        certificate: File | null;
        password: string;
        valid_until: string;
    }>({
        certificate: null,
        password: '',
        valid_until: '',
    });
    const current = certificates.find((c) => c.status === 'vigente');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(configuration.certificates.store.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onFinish: () => form.reset('password'),
        });
    };

    return (
        <>
            <Head title="Certificado digital" />
            <div className="grid gap-6 lg:grid-cols-5">
                <Card className="lg:col-span-3">
                    <form onSubmit={submit}>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <FileKey2 className="size-4" aria-hidden />
                                Subir o renovar el certificado
                            </CardTitle>
                            <CardDescription>
                                El archivo .pfx y su contraseña se envían
                                directamente a la API SUNAT, que firma los
                                comprobantes. El sistema no los guarda.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="certificate">
                                    Archivo del certificado (.pfx o .p12)
                                </Label>
                                <Input
                                    id="certificate"
                                    type="file"
                                    accept=".pfx,.p12"
                                    onChange={(e) =>
                                        form.setData(
                                            'certificate',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                    required
                                />
                                <InputError message={form.errors.certificate} />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        Contraseña del certificado
                                    </Label>
                                    <Input
                                        id="password"
                                        type="password"
                                        autoComplete="off"
                                        value={form.data.password}
                                        onChange={(e) =>
                                            form.setData(
                                                'password',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <InputError
                                        message={form.errors.password}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="valid_until">
                                        Vence el{' '}
                                        <span className="font-normal text-muted-foreground">
                                            (opcional)
                                        </span>
                                    </Label>
                                    <Input
                                        id="valid_until"
                                        type="date"
                                        value={form.data.valid_until}
                                        onChange={(e) =>
                                            form.setData(
                                                'valid_until',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.valid_until}
                                    />
                                </div>
                            </div>
                            {form.progress && (
                                <Progress
                                    value={form.progress.percentage}
                                    aria-label="Subiendo certificado"
                                />
                            )}
                        </CardContent>
                        <Can permission="settings.company.manage">
                            <CardFooter className="justify-end border-t pt-6">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing && (
                                        <LoaderCircle className="size-4 animate-spin" />
                                    )}
                                    Enviar a la API
                                </Button>
                            </CardFooter>
                        </Can>
                    </form>
                </Card>

                <div className="lg:col-span-2">
                    {current ? (
                        <Alert>
                            <ShieldCheck className="text-success" />
                            <AlertTitle>Certificado vigente</AlertTitle>
                            <AlertDescription>
                                {current.original_filename}, cargado el{' '}
                                {formatDateTime(current.uploaded_at)}
                                {current.valid_until &&
                                    `. Vence el ${current.valid_until}`}
                                .
                            </AlertDescription>
                        </Alert>
                    ) : (
                        <Alert>
                            <AlertTitle>
                                Sin certificado registrado en el sistema
                            </AlertTitle>
                            <AlertDescription>
                                Si ya lo subiste en el panel del proveedor de la
                                API, puedes volver a subirlo aquí para dejar
                                constancia.
                            </AlertDescription>
                        </Alert>
                    )}
                </div>

                <Card className="lg:col-span-5">
                    <CardHeader>
                        <CardTitle>Historial</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {certificates.length === 0 ? (
                            <EmptyState title="Aún no se ha subido ningún certificado" />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Archivo</TableHead>
                                        <TableHead>Subido</TableHead>
                                        <TableHead className="hidden md:table-cell">
                                            Por
                                        </TableHead>
                                        <TableHead>Vence</TableHead>
                                        <TableHead>Estado</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {certificates.map((c) => (
                                        <TableRow key={c.id}>
                                            <TableCell className="max-w-48 truncate">
                                                {c.original_filename}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap tabular-nums">
                                                {formatDateTime(c.uploaded_at)}
                                            </TableCell>
                                            <TableCell className="hidden md:table-cell">
                                                {c.uploaded_by ?? '—'}
                                            </TableCell>
                                            <TableCell className="tabular-nums">
                                                {c.valid_until ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    tone={
                                                        c.status === 'vigente'
                                                            ? 'success'
                                                            : 'neutral'
                                                    }
                                                >
                                                    {c.status === 'vigente'
                                                        ? 'Vigente'
                                                        : 'Reemplazado'}
                                                </StatusBadge>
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
