import { Link, useForm } from '@inertiajs/react';
import { AlertTriangle, Ban, LoaderCircle } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import billing from '@/routes/billing';

export type VoidPlan = {
    route:
        | 'baja'
        | 'resumen_anulacion'
        | 'nota_credito'
        | 'local'
        | 'no_disponible';
    message: string;
    deadline: string;
    days_left: number;
    alert: boolean;
};

const titles: Record<VoidPlan['route'], string> = {
    baja: 'Comunicación de baja (RA)',
    resumen_anulacion: 'Resumen diario de anulación (RC)',
    nota_credito: 'Nota de crédito por anulación (motivo 01)',
    local: 'Anulación en el sistema',
    no_disponible: 'No se puede anular ahora',
};

/**
 * Anulación de un comprobante: muestra la vía que corresponde según el
 * estado y el plazo (VoidingService::plan) y pide el motivo.
 */
export function VoidDialog({
    documentId,
    number,
    plan,
    minLength,
    onClose,
}: {
    documentId: number;
    number: string;
    plan: VoidPlan;
    minLength: number;
    onClose: () => void;
}) {
    const form = useForm({ reason: '' });
    const errors = form.errors as Record<string, string>;
    const canSubmit =
        plan.route === 'baja' ||
        plan.route === 'resumen_anulacion' ||
        plan.route === 'local';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(billing.void.url(documentId), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Anular {number}</DialogTitle>
                        <DialogDescription>
                            {titles[plan.route]}
                        </DialogDescription>
                    </DialogHeader>

                    <Alert
                        variant={
                            plan.route === 'no_disponible'
                                ? 'destructive'
                                : 'default'
                        }
                    >
                        {plan.alert && plan.days_left >= 0 ? (
                            <AlertTriangle />
                        ) : (
                            <Ban />
                        )}
                        <AlertTitle>
                            {plan.route === 'baja' ||
                            plan.route === 'resumen_anulacion'
                                ? plan.days_left === 0
                                    ? 'Hoy vence el plazo'
                                    : `Quedan ${plan.days_left} día(s) de plazo`
                                : titles[plan.route]}
                        </AlertTitle>
                        <AlertDescription>
                            {plan.message}
                            {(plan.route === 'baja' ||
                                plan.route === 'resumen_anulacion') &&
                                ' La venta, el stock y la devolución de dinero se aplican cuando SUNAT acepte.'}
                        </AlertDescription>
                    </Alert>

                    {canSubmit && (
                        <div className="grid gap-2">
                            <Label htmlFor="void-reason">Motivo</Label>
                            <Textarea
                                id="void-reason"
                                value={form.data.reason}
                                onChange={(e) =>
                                    form.setData('reason', e.target.value)
                                }
                                minLength={minLength}
                                maxLength={250}
                                required
                                autoFocus
                            />
                            <InputError
                                message={
                                    errors.reason ??
                                    errors.document ??
                                    errors.sale
                                }
                            />
                        </div>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancelar
                        </Button>
                        {plan.route === 'nota_credito' && (
                            <Button asChild>
                                <Link
                                    href={billing.notes.create(
                                        {
                                            document: documentId,
                                            kind: 'credito',
                                        },
                                        { query: { motivo: '01' } },
                                    )}
                                >
                                    Emitir nota de crédito
                                </Link>
                            </Button>
                        )}
                        {canSubmit && (
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={form.processing}
                            >
                                {form.processing && (
                                    <LoaderCircle className="animate-spin" />
                                )}
                                Anular
                            </Button>
                        )}
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
