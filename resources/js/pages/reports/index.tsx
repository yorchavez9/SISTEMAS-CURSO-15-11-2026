import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { ExportsList } from '@/components/reports/exports-list';
import type { ReportExportRow } from '@/components/reports/exports-list';
import { EmptyState } from '@/components/shared/empty-state';
import { PageHeader } from '@/components/shared/page-header';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import reports from '@/routes/reports';

type ReportItem = {
    key: string;
    title: string;
    description: string;
    group: string;
};

export default function ReportsIndex({
    reports: items,
    exports,
}: {
    reports: ReportItem[];
    exports: ReportExportRow[];
}) {
    const groups = items.reduce<Record<string, ReportItem[]>>((acc, item) => {
        (acc[item.group] ??= []).push(item);

        return acc;
    }, {});

    return (
        <>
            <Head title="Reportes" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Reportes"
                    description="Consulta en pantalla y exporta a Excel o PDF."
                />

                {items.length === 0 && (
                    <EmptyState
                        icon={ChevronRight}
                        title="No tienes reportes disponibles"
                        description="Tu rol no incluye permisos para los reportes."
                    />
                )}

                <Link href={reports.fiscal.index()} className="group">
                    <Card className="transition-colors group-hover:bg-muted/40">
                        <CardHeader>
                            <CardTitle className="flex items-center justify-between text-base">
                                Reportes fiscales de la API
                                <ChevronRight
                                    className="size-4 text-muted-foreground"
                                    aria-hidden
                                />
                            </CardTitle>
                            <CardDescription>
                                Registro de Ventas (Excel o PDF), consolidado,
                                notas, cobranzas, por cliente, por sucursal y
                                paquete contable (ZIP).
                            </CardDescription>
                        </CardHeader>
                    </Card>
                </Link>

                {Object.entries(groups).map(([group, list]) => (
                    <section key={group} className="space-y-3">
                        <h2 className="text-sm font-medium text-muted-foreground">
                            {group}
                        </h2>
                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {list.map((r) => (
                                <Link
                                    key={r.key}
                                    href={reports.show(r.key)}
                                    className="group"
                                >
                                    <Card className="h-full transition-colors group-hover:bg-muted/40">
                                        <CardHeader>
                                            <CardTitle className="flex items-center justify-between text-base">
                                                {r.title}
                                                <ChevronRight
                                                    className="size-4 text-muted-foreground"
                                                    aria-hidden
                                                />
                                            </CardTitle>
                                            <CardDescription>
                                                {r.description}
                                            </CardDescription>
                                        </CardHeader>
                                    </Card>
                                </Link>
                            ))}
                        </div>
                    </section>
                ))}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Mis exportaciones
                        </CardTitle>
                        <CardDescription>
                            Los archivos se conservan unos días y luego se
                            eliminan.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ExportsList exports={exports} showReport />
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ReportsIndex.layout = {
    breadcrumbs: [{ title: 'Reportes', href: reports.index() }],
};
