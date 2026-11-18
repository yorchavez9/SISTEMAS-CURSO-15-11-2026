import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, PackageCheck, Send, Truck, X } from 'lucide-react';
import { InventoryStatusBadge } from '@/components/inventory/inventory-status-badge';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { Money } from '@/components/shared/money';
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
import { Card, CardContent } from '@/components/ui/card';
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
import billing from '@/routes/billing';
import inventory from '@/routes/inventory';
import type { TransferDetail } from '@/types';

export default function TransferShow({
    transfer,
}: {
    transfer: TransferDetail;
}) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });

    return (
        <>
            <Head title={`Transferencia ${transfer.code}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Transferencia ${transfer.code}`}
                    description={`${transfer.from} → ${transfer.to}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={inventory.transfers.index()}>
                                    Volver
                                </Link>
                            </Button>
                            {transfer.status !== 'anulada' && (
                                <Can permission="billing.guides">
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={billing.guides.create({
                                                query: {
                                                    transferencia: transfer.id,
                                                },
                                            })}
                                        >
                                            <Truck /> Guía de remisión
                                        </Link>
                                    </Button>
                                </Can>
                            )}
                            <Can permission="inventory.transfer">
                                {(transfer.status === 'borrador' ||
                                    transfer.status === 'enviada') && (
                                    <AlertDialog>
                                        <AlertDialogTrigger asChild>
                                            <Button variant="ghost">
                                                <X /> Anular
                                            </Button>
                                        </AlertDialogTrigger>
                                        <AlertDialogContent>
                                            <AlertDialogHeader>
                                                <AlertDialogTitle>
                                                    ¿Anular la transferencia{' '}
                                                    {transfer.code}?
                                                </AlertDialogTitle>
                                                <AlertDialogDescription>
                                                    {transfer.status ===
                                                    'enviada'
                                                        ? `La mercadería en tránsito vuelve al stock de ${transfer.from}.`
                                                        : 'El borrador quedará anulado; no hubo movimientos de stock.'}
                                                </AlertDialogDescription>
                                            </AlertDialogHeader>
                                            <AlertDialogFooter>
                                                <AlertDialogCancel>
                                                    Cancelar
                                                </AlertDialogCancel>
                                                <AlertDialogAction
                                                    onClick={() =>
                                                        post(
                                                            inventory.transfers.cancel.url(
                                                                transfer.id,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    Anular
                                                </AlertDialogAction>
                                            </AlertDialogFooter>
                                        </AlertDialogContent>
                                    </AlertDialog>
                                )}
                                {transfer.status === 'borrador' && (
                                    <Button
                                        onClick={() =>
                                            post(
                                                inventory.transfers.send.url(
                                                    transfer.id,
                                                ),
                                            )
                                        }
                                    >
                                        <Send /> Enviar
                                    </Button>
                                )}
                                {transfer.status === 'enviada' && (
                                    <Button
                                        onClick={() =>
                                            post(
                                                inventory.transfers.receive.url(
                                                    transfer.id,
                                                ),
                                            )
                                        }
                                    >
                                        <PackageCheck /> Confirmar recepción
                                    </Button>
                                )}
                            </Can>
                        </>
                    }
                />
                <InputError message={errors.items ?? errors.transfer} />

                <Card>
                    <CardContent className="grid gap-4 pt-6 text-sm sm:grid-cols-4">
                        <div>
                            <div className="text-muted-foreground">Estado</div>
                            <InventoryStatusBadge status={transfer.status} />
                        </div>
                        <div>
                            <div className="text-muted-foreground">Ruta</div>
                            <span className="flex items-center gap-1.5">
                                {transfer.from}{' '}
                                <ArrowRight
                                    className="size-3.5"
                                    aria-label="hacia"
                                />{' '}
                                {transfer.to}
                            </span>
                        </div>
                        <div>
                            <div className="text-muted-foreground">Enviada</div>
                            {transfer.sent_at
                                ? formatDateTime(transfer.sent_at)
                                : '—'}
                        </div>
                        <div>
                            <div className="text-muted-foreground">
                                Recibida
                            </div>
                            {transfer.received_at
                                ? formatDateTime(transfer.received_at)
                                : '—'}
                        </div>
                        <div className="sm:col-span-4">
                            <div className="text-muted-foreground">
                                Registrada
                            </div>
                            {formatDateTime(transfer.created_at)} ·{' '}
                            {transfer.creator}
                            {transfer.notes && ` · ${transfer.notes}`}
                        </div>
                    </CardContent>
                </Card>

                <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Producto</TableHead>
                                <TableHead className="text-right">
                                    Cantidad
                                </TableHead>
                                <TableHead className="text-right">
                                    Costo unit.
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {transfer.items.map((item) => (
                                <TableRow key={item.id}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {item.name}
                                        </div>
                                        <div className="font-mono text-xs text-muted-foreground">
                                            {item.code}
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {formatQuantity(item.quantity)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {item.unit_cost ? (
                                            <Money amount={item.unit_cost} />
                                        ) : (
                                            <span className="text-muted-foreground">
                                                Al enviar
                                            </span>
                                        )}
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

TransferShow.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Transferencias', href: inventory.transfers.index() },
    ],
};
