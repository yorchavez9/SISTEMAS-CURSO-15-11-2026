import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/shared/page-header';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import configuration from '@/routes/configuration';

const tabs = [
    { title: 'Resumen', href: configuration.index() },
    { title: 'Integración API', href: configuration.integration.edit() },
    { title: 'Empresa', href: configuration.company.edit() },
    { title: 'Sucursales', href: configuration.establishments.index() },
    { title: 'Series', href: configuration.series.index() },
    { title: 'Certificado', href: configuration.certificates.index() },
    { title: 'Preferencias', href: configuration.preferences.edit() },
    { title: 'Medios de pago', href: configuration.paymentMethods.index() },
    { title: 'Sincronización', href: configuration.sync.index() },
];

/**
 * Configuración centralizada (docs/analisis/05 §10). Cada pestaña es una
 * página Inertia con su propia URL, para poder enlazarlas directamente.
 */
export default function ConfigurationLayout({
    children,
}: {
    children: ReactNode;
}) {
    const { currentUrl } = useCurrentUrl();
    const active =
        tabs
            .map((tab) => toUrl(tab.href))
            .filter((url) => url !== toUrl(configuration.index()))
            .find((url) => currentUrl.startsWith(url)) ??
        toUrl(configuration.index());

    return (
        <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <PageHeader
                title="Configuración"
                description="Conexión con la API SUNAT, datos de la empresa, sucursales, series y preferencias de operación. Los demás módulos usan esta configuración automáticamente."
            />
            <Tabs
                value={active}
                className="-mx-1 overflow-x-auto overflow-y-hidden px-1 pb-1"
            >
                <TabsList>
                    {tabs.map((tab) => (
                        <TabsTrigger
                            key={tab.title}
                            value={toUrl(tab.href)}
                            asChild
                        >
                            <Link href={tab.href} prefetch preserveScroll>
                                {tab.title}
                            </Link>
                        </TabsTrigger>
                    ))}
                </TabsList>
            </Tabs>
            <div className="min-w-0">{children}</div>
        </div>
    );
}
