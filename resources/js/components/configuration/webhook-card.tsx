import { router } from '@inertiajs/react';
import { Copy, Webhook } from 'lucide-react';
import { toast } from 'sonner';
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
import { formatDateTime } from '@/lib/dates';
import configuration from '@/routes/configuration';

export type WebhookInfo = {
    enabled: boolean;
    token_last4: string | null;
    enabled_at: string | null;
    events: number;
    last_event_at: string | null;
};

/**
 * URL del webhook que se registra en el proveedor de la API. El token se
 * muestra completo una sola vez (al generarlo); después solo los 4 últimos.
 */
export function WebhookCard({
    webhook,
    freshUrl,
    canManage,
}: {
    webhook: WebhookInfo;
    freshUrl: string | null;
    canManage: boolean;
}) {
    const copy = (url: string) =>
        navigator.clipboard
            ?.writeText(url)
            .then(() => toast.success('URL copiada.'))
            .catch(() =>
                toast.error(
                    'No se pudo copiar: selecciónala y cópiala a mano.',
                ),
            );

    return (
        <Card className="lg:col-span-5">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Webhook className="size-4" /> Webhook de la API
                </CardTitle>
                <CardDescription>
                    Opcional. Si el proveedor de la API envía avisos, el sistema
                    vuelve a consultar el comprobante al instante en lugar de
                    esperar la siguiente consulta programada. La colección no
                    documenta el formato del aviso: se usa solo como señal.
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
                {freshUrl && (
                    <Alert>
                        <AlertTitle>
                            Copia esta URL y regístrala en el proveedor
                        </AlertTitle>
                        <AlertDescription className="space-y-2">
                            <div className="flex gap-2">
                                <Input
                                    readOnly
                                    value={freshUrl}
                                    className="font-mono text-xs"
                                    onFocus={(e) => e.target.select()}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Copiar URL"
                                    onClick={() => copy(freshUrl)}
                                >
                                    <Copy />
                                </Button>
                            </div>
                            <p>
                                Por seguridad no se volverá a mostrar completa.
                            </p>
                        </AlertDescription>
                    </Alert>
                )}
                <p>
                    {webhook.enabled
                        ? `Activo desde ${formatDateTime(webhook.enabled_at)} · token terminado en ${webhook.token_last4} · ${webhook.events} aviso(s) recibido(s)${webhook.last_event_at ? `, el último ${formatDateTime(webhook.last_event_at)}` : ''}.`
                        : 'Desactivado.'}
                </p>
                {canManage && (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant={webhook.enabled ? 'outline' : 'default'}
                            onClick={() =>
                                router.post(
                                    configuration.webhook.store.url(),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {webhook.enabled
                                ? 'Regenerar URL'
                                : 'Activar webhook'}
                        </Button>
                        {webhook.enabled && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() =>
                                    router.delete(
                                        configuration.webhook.destroy.url(),
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Desactivar
                            </Button>
                        )}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
