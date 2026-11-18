import { Head, router, setLayoutProps, usePage } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Filter } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { ExportsList } from '@/components/reports/exports-list';
import type { ReportExportRow } from '@/components/reports/exports-list';
import { PageHeader } from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatMoney } from '@/lib/money';
import reports from '@/routes/reports';
import { DatePicker } from '@/components/shared/date-picker';

type FilterDef = {
    key: string;
    label: string;
    type: 'date_range' | 'establishment' | 'select' | 'text' | 'checkbox';
    options?: Record<string, string>;
};
type ColumnDef = {
    key: string;
    label: string;
    type: 'text' | 'money' | 'number' | 'date' | 'datetime' | 'percent';
    total?: boolean;
};
type Value = string | number | null;

const ALL = '__todos__';
const numeric = (type: ColumnDef['type']) =>
    type === 'money' || type === 'number' || type === 'percent';

function format(value: Value | undefined, type: ColumnDef['type']): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    switch (type) {
        case 'money':
            return formatMoney(value);
        case 'percent':
            return `${Number(value).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} %`;
        case 'number':
            return Number(value).toLocaleString('es-PE', {
                maximumFractionDigits: 4,
            });
        case 'date':
            return String(value).split('-').reverse().join('/');
        case 'datetime': {
            const [d, t] = String(value).split(' ');

            return `${d.split('-').reverse().join('/')} ${t ?? ''}`.trim();
        }
        default:
            return String(value);
    }
}

export default function ReportShow({
    report,
    parameters,
    summary,
    establishments,
    allBranches,
    preview,
    formats,
    canExport,
    exports,
}: {
    report: {
        key: string;
        title: string;
        description: string;
        filters: FilterDef[];
        columns: ColumnDef[];
    };
    parameters: Record<string, Value>;
    summary: string;
    establishments: { id: number; label: string }[];
    allBranches: boolean;
    preview: {
        rows: Record<string, Value>[];
        truncated: boolean;
        totals: Record<string, string> | null;
        limit: number;
    };
    formats: Record<string, string>;
    canExport: boolean;
    exports: ReportExportRow[];
}) {
    const errors = usePage().props.errors as Record<string, string>;
    setLayoutProps({
        breadcrumbs: [
            { title: 'Reportes', href: reports.index() },
            { title: report.title, href: reports.show(report.key) },
        ],
    });
    const [values, setValues] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            Object.entries(parameters).map(([k, v]) => [
                k,
                v === null ? '' : String(v),
            ]),
        ),
    );
    const [exporting, setExporting] = useState<string | null>(null);
    const set = (key: string, value: string) =>
        setValues((current) => ({ ...current, [key]: value }));
    const query = () =>
        Object.fromEntries(Object.entries(values).filter(([, v]) => v !== ''));

    const apply = (event: FormEvent) => {
        event.preventDefault();
        router.get(reports.show.url(report.key), query(), {
            preserveScroll: true,
        });
    };

    const exportAs = (format: string) => {
        setExporting(format);
        router.post(
            reports.export.url(report.key),
            { ...query(), format },
            {
                preserveScroll: true,
                onFinish: () => setExporting(null),
            },
        );
    };

    const hasTotals =
        preview.totals !== null &&
        Object.keys(preview.totals).length > 0 &&
        preview.rows.length > 0;

    return (
        <>
            <Head title={report.title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={report.title}
                    description={report.description}
                    actions={
                        canExport && (
                            <div className="flex gap-2">
                                {Object.entries(formats).map(
                                    ([format, name]) => (
                                        <Button
                                            key={format}
                                            variant="outline"
                                            disabled={exporting !== null}
                                            onClick={() => exportAs(format)}
                                        >
                                            {format === 'pdf' ? (
                                                <FileText />
                                            ) : (
                                                <FileSpreadsheet />
                                            )}
                                            Exportar a {name}
                                        </Button>
                                    ),
                                )}
                            </div>
                        )
                    }
                />

                <form
                    onSubmit={apply}
                    className="flex flex-wrap items-end gap-3 rounded-xl bg-card p-4 shadow-soft"
                >
                    {report.filters.map((f) => {
                        switch (f.type) {
                            case 'date_range':
                                return (
                                    <div key={f.key} className="flex gap-3">
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="r-from">
                                                Desde
                                            </Label>
                                            <DatePicker
                                                clearable
                                                id="r-from"
                                                className="w-40"
                                                value={values.desde ?? ''}
                                                onChange={(value) =>
                                                    set('desde', value)
                                                }
                                            />
                                            <InputError
                                                message={errors.desde}
                                            />
                                        </div>
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="r-to">Hasta</Label>
                                            <DatePicker
                                                clearable
                                                id="r-to"
                                                className="w-40"
                                                value={values.hasta ?? ''}
                                                onChange={(value) =>
                                                    set('hasta', value)
                                                }
                                            />
                                        </div>
                                    </div>
                                );
                            case 'establishment':
                                return (
                                    <div key={f.key} className="grid gap-1.5">
                                        <Label htmlFor="r-branch">
                                            {f.label}
                                        </Label>
                                        <Select
                                            value={values.sucursal || ALL}
                                            onValueChange={(v) =>
                                                set(
                                                    'sucursal',
                                                    v === ALL ? '' : v,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="r-branch"
                                                className="w-52"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {allBranches && (
                                                    <SelectItem value={ALL}>
                                                        Todas
                                                    </SelectItem>
                                                )}
                                                {establishments.map((e) => (
                                                    <SelectItem
                                                        key={e.id}
                                                        value={String(e.id)}
                                                    >
                                                        {e.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                );
                            case 'select':
                                return (
                                    <div key={f.key} className="grid gap-1.5">
                                        <Label htmlFor={`r-${f.key}`}>
                                            {f.label}
                                        </Label>
                                        <Select
                                            value={values[f.key] || ALL}
                                            onValueChange={(v) =>
                                                set(f.key, v === ALL ? '' : v)
                                            }
                                        >
                                            <SelectTrigger
                                                id={`r-${f.key}`}
                                                className="w-52"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={ALL}>
                                                    Todos
                                                </SelectItem>
                                                {Object.entries(
                                                    f.options ?? {},
                                                ).map(([value, name]) => (
                                                    <SelectItem
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                );
                            case 'text':
                                return (
                                    <div key={f.key} className="grid gap-1.5">
                                        <Label htmlFor={`r-${f.key}`}>
                                            {f.label}
                                        </Label>
                                        <Input
                                            id={`r-${f.key}`}
                                            className="w-44"
                                            value={values[f.key] ?? ''}
                                            onChange={(e) =>
                                                set(f.key, e.target.value)
                                            }
                                        />
                                    </div>
                                );
                            case 'checkbox':
                                return (
                                    <label
                                        key={f.key}
                                        className="flex h-9 items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={values[f.key] === '1'}
                                            onCheckedChange={(c) =>
                                                set(
                                                    f.key,
                                                    c === true ? '1' : '',
                                                )
                                            }
                                        />
                                        {f.label}
                                    </label>
                                );
                        }
                    })}
                    <Button type="submit">
                        <Filter /> Aplicar
                    </Button>
                </form>
                <InputError message={errors.format} />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Vista previa
                        </CardTitle>
                        <CardDescription>
                            {summary}
                            {preview.truncated &&
                                ` · Se muestran las primeras ${preview.limit} filas; exporta para ver todas y los totales.`}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        {report.columns.map((c) => (
                                            <TableHead
                                                key={c.key}
                                                className={
                                                    numeric(c.type)
                                                        ? 'text-right whitespace-nowrap'
                                                        : 'whitespace-nowrap'
                                                }
                                            >
                                                {c.label}
                                            </TableHead>
                                        ))}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {preview.rows.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={report.columns.length}
                                                className="py-10 text-center text-muted-foreground"
                                            >
                                                Sin datos para los filtros
                                                elegidos.
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {preview.rows.map((row, i) => (
                                        <TableRow key={i}>
                                            {report.columns.map((c) => (
                                                <TableCell
                                                    key={c.key}
                                                    className={
                                                        numeric(c.type)
                                                            ? 'text-right whitespace-nowrap tabular-nums'
                                                            : 'max-w-72 truncate'
                                                    }
                                                >
                                                    {format(row[c.key], c.type)}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                </TableBody>
                                {hasTotals && (
                                    <TableFooter>
                                        <TableRow>
                                            {report.columns.map((c, i) => (
                                                <TableCell
                                                    key={c.key}
                                                    className={
                                                        numeric(c.type)
                                                            ? 'text-right whitespace-nowrap tabular-nums'
                                                            : ''
                                                    }
                                                >
                                                    {i === 0
                                                        ? 'Total'
                                                        : format(
                                                              preview.totals?.[
                                                                  c.key
                                                              ] ?? null,
                                                              c.type,
                                                          )}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    </TableFooter>
                                )}
                            </Table>
                        </div>
                    </CardContent>
                </Card>

                {canExport && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Exportaciones de este reporte
                            </CardTitle>
                            <CardDescription>
                                Se generan en segundo plano con los filtros
                                aplicados.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ExportsList exports={exports} />
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}
