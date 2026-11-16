import { Deferred, Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CircleAlert,
    FileCheck2,
    FileClock,
    FileX2,
    Settings2,
} from 'lucide-react';
import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    LabelList,
    XAxis,
    YAxis,
} from 'recharts';
import { EmptyState } from '@/components/shared/empty-state';
import { Money } from '@/components/shared/money';
import { PageHeader } from '@/components/shared/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { dashboard } from '@/routes';
import sales from '@/routes/sales';

type Amount = { total: string; count: number };
type Ranked = { label: string; total: string };

type DashboardData = {
    kpis: {
        today: Amount;
        week: Amount;
        month: Amount;
        range: Amount;
        income: string;
        receivable: string;
        documents: {
            accepted_invoices: number;
            accepted_receipts: number;
            pending: number;
            rejected: number;
        };
    };
    daily: { date: string; total: string; count: number }[];
    byMethod: Ranked[];
    byEstablishment: Ranked[];
    byKind: Ranked[];
    topProducts: {
        product_id: number;
        code: string;
        name: string;
        quantity: string;
        total: string;
    }[];
    recentSales: {
        id: number;
        code: string;
        customer: string | null;
        kind: string;
        total: string;
        status: string;
        document_status: string;
        issued_at: string;
    }[];
    alerts: {
        key: string;
        level: 'warning' | 'critical';
        title: string;
        detail: string;
    }[];
    generatedAt: string;
};

type Filters = {
    sucursal: number | null;
    desde: string;
    hasta: string;
    all_branches: boolean;
};

type Fiscal = {
    ok: boolean;
    data: Record<string, unknown> | null;
    message: string | null;
} | null;

const salesConfig = {
    total: { label: 'Ventas', color: 'var(--chart-1)' },
} satisfies ChartConfig;

const compact = (value: number) =>
    new Intl.NumberFormat('es-PE', {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(value);

const shortDate = (iso: string) => iso.slice(8, 10) + '/' + iso.slice(5, 7);

function StatTile({
    title,
    amount,
    hint,
}: {
    title: string;
    amount: string;
    hint?: string;
}) {
    return (
        <Card className="gap-1 py-4">
            <CardHeader className="px-4">
                <CardDescription>{title}</CardDescription>
            </CardHeader>
            <CardContent className="px-4">
                <div className="text-2xl font-semibold tracking-tight">
                    <Money amount={amount} />
                </div>
                {hint && (
                    <p className="text-xs text-muted-foreground">{hint}</p>
                )}
            </CardContent>
        </Card>
    );
}

function CountTile({
    title,
    value,
    icon: Icon,
    href,
}: {
    title: string;
    value: number;
    icon: typeof FileCheck2;
    href?: string;
}) {
    const body = (
        <Card className="gap-1 py-4 transition-colors hover:bg-muted/40">
            <CardContent className="flex items-center gap-3 px-4">
                <Icon className="size-5 text-muted-foreground" aria-hidden />
                <div>
                    <div className="text-2xl font-semibold tabular-nums">
                        {value}
                    </div>
                    <div className="text-xs text-muted-foreground">{title}</div>
                </div>
            </CardContent>
        </Card>
    );

    return href ? <Link href={href}>{body}</Link> : body;
}

/**
 * Barras horizontales ordenadas (de mayor a menor), un solo tono: comparar
 * partes de un total. Cada barra lleva su monto como etiqueta.
 */
function RankedBars({
    title,
    description,
    rows,
}: {
    title: string;
    description: string;
    rows: Ranked[];
}) {
    const data = rows.map((r) => ({ label: r.label, total: Number(r.total) }));

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">{title}</CardTitle>
                <CardDescription>{description}</CardDescription>
            </CardHeader>
            <CardContent>
                {data.length === 0 ? (
                    <p className="py-8 text-center text-sm text-muted-foreground">
                        Sin datos en el rango.
                    </p>
                ) : (
                    <ChartContainer
                        config={salesConfig}
                        className="aspect-auto w-full"
                        style={{ height: Math.max(120, data.length * 36 + 16) }}
                    >
                        <BarChart
                            data={data}
                            layout="vertical"
                            margin={{ left: 0, right: 72 }}
                            barCategoryGap={2}
                            accessibilityLayer
                        >
                            <YAxis
                                dataKey="label"
                                type="category"
                                tickLine={false}
                                axisLine={false}
                                width={110}
                            />
                            <XAxis dataKey="total" type="number" hide />
                            <ChartTooltip
                                cursor={false}
                                content={
                                    <ChartTooltipContent
                                        formatter={(v) =>
                                            formatMoney(Number(v))
                                        }
                                    />
                                }
                            />
                            <Bar
                                dataKey="total"
                                fill="var(--color-total)"
                                radius={[0, 4, 4, 0]}
                                maxBarSize={24}
                            >
                                <LabelList
                                    dataKey="total"
                                    position="right"
                                    className="fill-foreground"
                                    fontSize={12}
                                    formatter={(v: unknown) =>
                                        formatMoney(Number(v))
                                    }
                                />
                            </Bar>
                        </BarChart>
                    </ChartContainer>
                )}
            </CardContent>
        </Card>
    );
}

function FiscalStatus({ fiscal }: { fiscal: Fiscal }) {
    if (fiscal === null) {
        return null;
    }

    const available = fiscal.ok && fiscal.data?.disponible !== false;

    return (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
            {available ? (
                <FileCheck2 className="size-4" aria-hidden />
            ) : (
                <CircleAlert className="size-4" aria-hidden />
            )}
            {fiscal.ok
                ? `SUNAT según la API: ${available ? 'disponible' : 'con fallas'}${typeof fiscal.data?.mensaje === 'string' ? ` · ${fiscal.data.mensaje}` : ''}`
                : `Estado de SUNAT no disponible: ${fiscal.message ?? 'sin respuesta'}`}
        </p>
    );
}

export default function Dashboard({
    dashboard: data,
    filters,
    establishments,
    fiscal,
}: {
    dashboard: DashboardData | null;
    filters?: Filters;
    establishments?: { id: number; label: string }[];
    fiscal?: Fiscal;
}) {
    if (data === null || filters === undefined) {
        return (
            <>
                <Head title="Panel" />
                <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                    <PageHeader title="Panel" description="Bienvenido." />
                    <EmptyState
                        icon={Settings2}
                        title="No tienes acceso a los indicadores"
                        description="Usa el menú para ir a las opciones habilitadas para tu rol."
                    />
                </div>
            </>
        );
    }

    const apply = (
        changes: Partial<Record<'sucursal' | 'desde' | 'hasta', string>>,
    ) =>
        router.get(
            dashboard.url(),
            {
                sucursal: filters.sucursal ?? '',
                desde: filters.desde,
                hasta: filters.hasta,
                ...changes,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );

    const daily = data.daily.map((d) => ({ ...d, total: Number(d.total) }));
    const docs = data.kpis.documents;

    return (
        <>
            <Head title="Panel" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Panel"
                    description="Resumen de ventas, comprobantes e inventario."
                />

                {/* Filtros en una sola fila sobre los gráficos */}
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-branch">Sucursal</Label>
                        <Select
                            value={
                                filters.sucursal === null
                                    ? 'todas'
                                    : String(filters.sucursal)
                            }
                            onValueChange={(v) =>
                                apply({ sucursal: v === 'todas' ? '' : v })
                            }
                        >
                            <SelectTrigger id="f-branch" className="w-56">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {filters.all_branches && (
                                    <SelectItem value="todas">
                                        Todas las sucursales
                                    </SelectItem>
                                )}
                                {(establishments ?? []).map((e) => (
                                    <SelectItem key={e.id} value={String(e.id)}>
                                        {e.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-from">Desde</Label>
                        <Input
                            id="f-from"
                            type="date"
                            className="w-40"
                            value={filters.desde}
                            max={filters.hasta}
                            onChange={(e) =>
                                e.target.value &&
                                apply({ desde: e.target.value })
                            }
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-to">Hasta</Label>
                        <Input
                            id="f-to"
                            type="date"
                            className="w-40"
                            value={filters.hasta}
                            min={filters.desde}
                            onChange={(e) =>
                                e.target.value &&
                                apply({ hasta: e.target.value })
                            }
                        />
                    </div>
                    <div className="ml-auto text-right">
                        <Deferred
                            data="fiscal"
                            fallback={<Skeleton className="h-4 w-56" />}
                        >
                            <FiscalStatus fiscal={fiscal ?? null} />
                        </Deferred>
                        <p className="text-xs text-muted-foreground">
                            Actualizado {formatDateTime(data.generatedAt)}
                        </p>
                    </div>
                </div>

                {data.alerts.length > 0 && (
                    <div className="grid gap-3 md:grid-cols-2">
                        {data.alerts.map((a) => (
                            <Alert
                                key={a.key}
                                variant={
                                    a.level === 'critical'
                                        ? 'destructive'
                                        : 'default'
                                }
                            >
                                {a.level === 'critical' ? (
                                    <CircleAlert />
                                ) : (
                                    <AlertTriangle />
                                )}
                                <AlertTitle>
                                    <Badge
                                        variant={
                                            a.level === 'critical'
                                                ? 'destructive'
                                                : 'secondary'
                                        }
                                        className="mr-2"
                                    >
                                        {a.level === 'critical'
                                            ? 'Urgente'
                                            : 'Atención'}
                                    </Badge>
                                    {a.title}
                                </AlertTitle>
                                <AlertDescription>{a.detail}</AlertDescription>
                            </Alert>
                        ))}
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    <StatTile
                        title="Ventas de hoy"
                        amount={data.kpis.today.total}
                        hint={`${data.kpis.today.count} venta(s)`}
                    />
                    <StatTile
                        title="Esta semana"
                        amount={data.kpis.week.total}
                        hint={`${data.kpis.week.count} venta(s)`}
                    />
                    <StatTile
                        title="Este mes"
                        amount={data.kpis.month.total}
                        hint={`${data.kpis.month.count} venta(s)`}
                    />
                    <StatTile
                        title="Ventas del rango"
                        amount={data.kpis.range.total}
                        hint={`${data.kpis.range.count} venta(s)`}
                    />
                    <StatTile
                        title="Ingresos del rango"
                        amount={data.kpis.income}
                        hint="Pagos cobrados"
                    />
                    <StatTile
                        title="Por cobrar"
                        amount={data.kpis.receivable}
                        hint="Saldo de ventas a crédito"
                    />
                </div>

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <CountTile
                        title="Facturas aceptadas"
                        value={docs.accepted_invoices}
                        icon={FileCheck2}
                    />
                    <CountTile
                        title="Boletas aceptadas"
                        value={docs.accepted_receipts}
                        icon={FileCheck2}
                    />
                    <CountTile
                        title="Comprobantes pendientes"
                        value={docs.pending}
                        icon={FileClock}
                        href="/comprobantes"
                    />
                    <CountTile
                        title="Rechazados o con error"
                        value={docs.rejected}
                        icon={FileX2}
                        href="/comprobantes"
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Ventas por día
                        </CardTitle>
                        <CardDescription>
                            Últimos {daily.length} días hasta{' '}
                            {shortDate(filters.hasta)}, sin ventas anuladas.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ChartContainer
                            config={salesConfig}
                            className="aspect-auto h-64 w-full"
                        >
                            <AreaChart
                                data={daily}
                                margin={{ left: 4, right: 12 }}
                                accessibilityLayer
                            >
                                <CartesianGrid vertical={false} />
                                <XAxis
                                    dataKey="date"
                                    tickLine={false}
                                    axisLine={false}
                                    tickMargin={8}
                                    minTickGap={24}
                                    tickFormatter={shortDate}
                                />
                                <YAxis
                                    tickLine={false}
                                    axisLine={false}
                                    width={48}
                                    tickFormatter={(v: number) => compact(v)}
                                />
                                <ChartTooltip
                                    content={
                                        <ChartTooltipContent
                                            labelFormatter={(_, payload) => {
                                                const row = payload?.[0]
                                                    ?.payload as
                                                    | {
                                                          date: string;
                                                          count: number;
                                                      }
                                                    | undefined;

                                                return row
                                                    ? `${row.date.split('-').reverse().join('/')} · ${row.count} venta(s)`
                                                    : '';
                                            }}
                                            formatter={(v) =>
                                                formatMoney(Number(v))
                                            }
                                        />
                                    }
                                />
                                <Area
                                    dataKey="total"
                                    type="monotone"
                                    stroke="var(--color-total)"
                                    strokeWidth={2}
                                    fill="var(--color-total)"
                                    fillOpacity={0.15}
                                    activeDot={{ r: 4 }}
                                />
                            </AreaChart>
                        </ChartContainer>
                    </CardContent>
                </Card>

                <div className="grid gap-6 lg:grid-cols-2">
                    <RankedBars
                        title="Ingresos por medio de pago"
                        description="Pagos cobrados en el rango."
                        rows={data.byMethod}
                    />
                    <RankedBars
                        title="Ventas por tipo de comprobante"
                        description="Factura, boleta o nota de venta."
                        rows={data.byKind}
                    />
                    {data.byEstablishment.length > 1 && (
                        <RankedBars
                            title="Ventas por sucursal"
                            description="Todas las sucursales."
                            rows={data.byEstablishment}
                        />
                    )}
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Productos más vendidos
                            </CardTitle>
                            <CardDescription>
                                Por importe en el rango.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Producto</TableHead>
                                        <TableHead className="text-right">
                                            Cantidad
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Importe
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {data.topProducts.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={3}
                                                className="py-6 text-center text-muted-foreground"
                                            >
                                                Sin ventas en el rango.
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {data.topProducts.map((p) => (
                                        <TableRow
                                            key={`${p.product_id}-${p.code}`}
                                        >
                                            <TableCell>
                                                {p.name}
                                                <div className="font-mono text-xs text-muted-foreground">
                                                    {p.code}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {Number(
                                                    p.quantity,
                                                ).toLocaleString('es-PE', {
                                                    maximumFractionDigits: 4,
                                                })}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Money amount={p.total} />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Últimas ventas
                            </CardTitle>
                            <CardDescription>
                                Las 10 más recientes.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Venta</TableHead>
                                        <TableHead>Cliente</TableHead>
                                        <TableHead className="text-right">
                                            Total
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {data.recentSales.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={3}
                                                className="py-6 text-center text-muted-foreground"
                                            >
                                                Aún no hay ventas.
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {data.recentSales.map((s) => (
                                        <TableRow key={s.id}>
                                            <TableCell>
                                                <Link
                                                    href={sales.show(s.id)}
                                                    className="font-mono text-sm hover:underline"
                                                >
                                                    {s.code}
                                                </Link>
                                                <div className="text-xs text-muted-foreground">
                                                    {s.kind} ·{' '}
                                                    {formatDateTime(
                                                        s.issued_at,
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="max-w-48 truncate">
                                                {s.customer ?? 'Cliente varios'}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Money amount={s.total} />
                                                {s.status === 'anulada' && (
                                                    <div className="text-xs text-muted-foreground">
                                                        Anulada
                                                    </div>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Panel', href: dashboard() }],
};
