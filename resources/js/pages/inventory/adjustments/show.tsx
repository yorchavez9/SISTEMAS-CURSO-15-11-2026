import { Head, Link, router } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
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
import { usePage } from '@inertiajs/react';
import { formatDateTime } from '@/lib/dates';
import { formatQuantity } from '@/lib/quantity';
import inventory from '@/routes/inventory';
import type { AdjustmentDetail } from '@/types';

export default function AdjustmentShow({
    adjustment,
}: {
    adjustment: AdjustmentDetail;
}) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const isCount = adjustment.kind === 'conteo';
    const pending = adjustment.status === 'borrador';

    return (
        <>
            <Head title={`Ajuste ${adjustment.code}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Ajuste ${adjustment.code}`}
                    description={`${adjustment.kind_label} · ${adjustment.reason} · ${adjustment.warehouse}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={inventory.adjustments.index()}>
                                    Volver
                                </Link>
                            </Button>
                            {pending && (
                                <Can permission="inventory.adjust">
                                    <Button
                                        variant="ghost"
                                        onClick={() =>
                                            router.post(
                                                inventory.adjustments.cancel.url(
                                                    adjustment.id,
                                                ),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <X /> Anular
                                    </Button>
                                </Can>
                            )}
                            {pending && (
                                <Can permission="inventory.approve">
                                    <AlertDialog>
                                        <AlertDialogTrigger asChild>
                                            <Button>
                                                <Check /> Aprobar
                                            </Button>
                                        </AlertDialogTrigger>
                                        <AlertDialogContent>
                                            <AlertDialogHeader>
                                                <AlertDialogTitle>
                                                    ¿Aprobar el ajuste{' '}
                                                    {adjustment.code}?
                                                </AlertDialogTitle>
                                                <AlertDialogDescription>
                                                    Se aplicará al stock de{' '}
                                                    {adjustment.warehouse} y
                                                    quedará en el kardex. Un
                                                    ajuste aprobado no se puede
                                                    deshacer: se corrige con
                                                    otro ajuste.
                                                </AlertDialogDescription>
                                            </AlertDialogHeader>
                                            <AlertDialogFooter>
                                                <AlertDialogCancel>
                                                    Cancelar
                                                </AlertDialogCancel>
                                                <AlertDialogAction
                                                    onClick={() =>
                                                        router.post(
                                                            inventory.adjustments.approve.url(
                                                                adjustment.id,
                                                            ),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Aprobar
                                                </AlertDialogAction>
                                            </AlertDialogFooter>
                                        </AlertDialogContent>
                                    </AlertDialog>
                                </Can>
                            )}
                        </>
                    }
                />
                <InputError message={errors.items ?? errors.adjustment} />

                <Card>
                    <CardContent className="grid gap-4 pt-6 text-sm sm:grid-cols-4">
                        <div>
                            <div className="text-muted-foreground">Estado</div>
                            <InventoryStatusBadge status={adjustment.status} />
                        </div>
                        <div>
                            <div className="text-muted-foreground">
                                Registrado
                            </div>
                            {formatDateTime(adjustment.created_at)} ·{' '}
                            {adjustment.creator}
                        </div>
                        <div>
                            <div className="text-muted-foreground">
                                Aprobado
                            </div>
                            {adjustment.approved_at
                                ? `${formatDateTime(adjustment.approved_at)} · ${adjustment.approver}`
                                : '—'}
                        </div>
                        <div>
                            <div className="text-muted-foreground">
                                Observaciones
                            </div>
                            {adjustment.notes ?? '—'}
                        </div>
                    </CardContent>
                </Card>

                <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Producto</TableHead>
                                {isCount && (
                                    <TableHead className="text-right">
                                        Stock del sistema
                                    </TableHead>
                                )}
                                <TableHead className="text-right">
                                    {isCount ? 'Contado' : 'Cantidad'}
                                </TableHead>
                                {isCount && (
                                    <TableHead className="text-right">
                                        Diferencia
                                    </TableHead>
                                )}
                                {!isCount && adjustment.kind === 'entrada' && (
                                    <TableHead className="text-right">
                                        Costo unit.
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {adjustment.items.map((item) => (
                                <TableRow key={item.id}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {item.name}
                                        </div>
                                        <div className="font-mono text-xs text-muted-foreground">
                                            {item.code}
                                        </div>
                                    </TableCell>
                                    {isCount && (
                                        <TableCell className="text-right tabular-nums">
                                            {item.system_quantity !== null
                                                ? formatQuantity(
                                                      item.system_quantity,
                                                  )
                                                : 'Al aprobar'}
                                        </TableCell>
                                    )}
                                    <TableCell className="text-right tabular-nums">
                                        {formatQuantity(item.quantity)}
                                    </TableCell>
                                    {isCount && (
                                        <TableCell className="text-right tabular-nums">
                                            {item.difference !== null
                                                ? `${Number(item.difference) > 0 ? '+' : ''}${formatQuantity(item.difference)}`
                                                : '—'}
                                        </TableCell>
                                    )}
                                    {!isCount &&
                                        adjustment.kind === 'entrada' && (
                                            <TableCell className="text-right">
                                                {item.unit_cost ? (
                                                    <Money
                                                        amount={item.unit_cost}
                                                    />
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Promedio
                                                    </span>
                                                )}
                                            </TableCell>
                                        )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>
        </>
    );
}

AdjustmentShow.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventory.stock.index() },
        { title: 'Ajustes', href: inventory.adjustments.index() },
    ],
};
