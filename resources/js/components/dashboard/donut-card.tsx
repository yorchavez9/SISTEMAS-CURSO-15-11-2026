import { Cell, Pie, PieChart } from 'recharts';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { ChartContainer, ChartTooltip } from '@/components/ui/chart';
import { formatMoney } from '@/lib/money';

export type DonutDatum = {
    label: string;
    value: number;
    /** Color fijo (p. ej. de estado); si no, la paleta categórica en orden. */
    color?: string;
};

const PALETTE = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
];
const MAX_SLICES = 5;

/**
 * Dona con total al centro y leyenda con monto y porcentaje (la identidad
 * nunca depende solo del color). Más de 5 partes: el resto va a «Otros».
 */
export function DonutCard({
    title,
    description,
    data,
    money = true,
    emptyText = 'Sin datos en el rango.',
}: {
    title: string;
    description?: string;
    data: DonutDatum[];
    money?: boolean;
    emptyText?: string;
}) {
    const sorted = [...data]
        .filter((d) => d.value > 0)
        .sort((a, b) => b.value - a.value);
    const slices =
        sorted.length > MAX_SLICES
            ? [
                  ...sorted.slice(0, MAX_SLICES - 1),
                  {
                      label: 'Otros',
                      value: sorted
                          .slice(MAX_SLICES - 1)
                          .reduce((t, d) => t + d.value, 0),
                      color: 'var(--muted-foreground)',
                  },
              ]
            : sorted;
    const total = slices.reduce((t, d) => t + d.value, 0);
    const colored = slices.map((d, i) => ({
        ...d,
        fill: d.color ?? PALETTE[i % PALETTE.length],
    }));
    const format = (v: number) =>
        money ? formatMoney(v) : v.toLocaleString('es-PE');

    return (
        <Card className="gap-4">
            <CardHeader>
                <CardTitle className="text-base">{title}</CardTitle>
                {description && (
                    <CardDescription>{description}</CardDescription>
                )}
            </CardHeader>
            <CardContent>
                {total === 0 ? (
                    <p className="py-10 text-center text-sm text-muted-foreground">
                        {emptyText}
                    </p>
                ) : (
                    <div className="flex flex-col items-center gap-5 sm:flex-row sm:items-center">
                        <div className="relative size-40 shrink-0">
                            <ChartContainer
                                config={{}}
                                className="aspect-square size-40"
                            >
                                <PieChart>
                                    <ChartTooltip
                                        cursor={false}
                                        content={({ active, payload }) => {
                                            const item = payload?.[0]
                                                ?.payload as
                                                | (DonutDatum & {
                                                      fill: string;
                                                  })
                                                | undefined;

                                            return active && item ? (
                                                <div className="rounded-lg bg-popover px-3 py-2 text-xs shadow-soft-md">
                                                    <div className="font-medium">
                                                        {item.label}
                                                    </div>
                                                    <div className="text-muted-foreground tabular-nums">
                                                        {format(item.value)} ·{' '}
                                                        {(
                                                            (item.value /
                                                                total) *
                                                            100
                                                        ).toFixed(1)}{' '}
                                                        %
                                                    </div>
                                                </div>
                                            ) : null;
                                        }}
                                    />
                                    <Pie
                                        data={colored}
                                        dataKey="value"
                                        nameKey="label"
                                        innerRadius={52}
                                        outerRadius={76}
                                        paddingAngle={slices.length > 1 ? 2 : 0}
                                        stroke="var(--card)"
                                        strokeWidth={2}
                                    >
                                        {colored.map((d) => (
                                            <Cell key={d.label} fill={d.fill} />
                                        ))}
                                    </Pie>
                                </PieChart>
                            </ChartContainer>
                            <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                <span className="text-xs text-muted-foreground">
                                    Total
                                </span>
                                <span className="text-sm font-semibold tabular-nums">
                                    {money
                                        ? formatMoney(total)
                                        : total.toLocaleString('es-PE')}
                                </span>
                            </div>
                        </div>
                        <ul className="w-full min-w-0 space-y-2">
                            {colored.map((d) => (
                                <li
                                    key={d.label}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <span
                                        className="size-2.5 shrink-0 rounded-full"
                                        style={{ background: d.fill }}
                                        aria-hidden
                                    />
                                    <span className="min-w-0 flex-1 truncate">
                                        {d.label}
                                    </span>
                                    <span className="text-muted-foreground tabular-nums">
                                        {((d.value / total) * 100).toFixed(0)} %
                                    </span>
                                    <span className="w-24 text-right font-medium tabular-nums">
                                        {format(d.value)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
