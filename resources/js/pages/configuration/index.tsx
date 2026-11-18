import { Head, Link } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Circle } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';
import configuration from '@/routes/configuration';
import type { ReadinessStep } from '@/types';

const links: Record<string, ReturnType<typeof configuration.index>> = {
    integration: configuration.integration.edit(),
    company: configuration.sync.index(),
    certificate: configuration.certificates.index(),
    establishment: configuration.establishments.index(),
    series: configuration.series.index(),
};

export default function ConfigurationIndex({
    steps,
}: {
    steps: ReadinessStep[];
}) {
    const done = steps.filter((step) => step.done).length;
    const ready = done === steps.length;

    return (
        <>
            <Head title="Configuración" />
            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>Lista para facturar</CardTitle>
                        <CardDescription>
                            Completa estos pasos para emitir comprobantes
                            electrónicos. Las ventas usarán esta configuración
                            sin volver a pedirla.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-5">
                        <div className="space-y-2">
                            <div className="flex justify-between text-sm">
                                <span className="text-muted-foreground">
                                    Progreso
                                </span>
                                <span className="tabular-nums">
                                    {done} de {steps.length}
                                </span>
                            </div>
                            <Progress
                                value={(done / steps.length) * 100}
                                aria-label="Progreso de configuración"
                            />
                        </div>
                        <ol className="divide-y divide-border/60 rounded-xl bg-card shadow-soft">
                            {steps.map((step) => (
                                <li
                                    key={step.key}
                                    className="flex items-center gap-3 p-3"
                                >
                                    {step.done ? (
                                        <CheckCircle2
                                            className="size-5 shrink-0 text-success"
                                            aria-label="Completo"
                                        />
                                    ) : (
                                        <Circle
                                            className="size-5 shrink-0 text-muted-foreground"
                                            aria-label="Pendiente"
                                        />
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-medium">
                                            {step.label}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {step.detail}
                                        </p>
                                    </div>
                                    {!step.done && links[step.key] && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            asChild
                                        >
                                            <Link href={links[step.key]}>
                                                Completar
                                                <ArrowRight />
                                            </Link>
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ol>
                    </CardContent>
                </Card>

                <div className="space-y-4">
                    {ready ? (
                        <Alert>
                            <CheckCircle2 className="text-success" />
                            <AlertTitle>Configuración completa</AlertTitle>
                            <AlertDescription>
                                La empresa está lista para emitir comprobantes
                                cuando se active el módulo de facturación.
                            </AlertDescription>
                        </Alert>
                    ) : (
                        <Alert>
                            <AlertTitle>Orden recomendado</AlertTitle>
                            <AlertDescription>
                                1) Integración API: URL, API KEY y API SECRET
                                (trae los datos de la empresa, sucursales y
                                series) · 2) Certificado · 3) Sucursal y series
                                predeterminadas.
                            </AlertDescription>
                        </Alert>
                    )}
                </div>
            </div>
        </>
    );
}
