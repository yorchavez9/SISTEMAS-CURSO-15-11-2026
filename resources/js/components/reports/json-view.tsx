import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

/**
 * Muestra una respuesta JSON cuya forma no está documentada: listas de
 * objetos como tabla, objetos como pares clave-valor y lo anidado como
 * secciones. No interpreta los datos; solo los presenta.
 */

type Json = string | number | boolean | null | Json[] | { [key: string]: Json };

const MAX_ROWS = 500;

const isObject = (v: Json): v is { [key: string]: Json } =>
    typeof v === 'object' && v !== null && !Array.isArray(v);

const humanize = (key: string) => {
    const text = key
        .replace(/[_-]+/g, ' ')
        .replace(/([a-z])([A-Z])/g, '$1 $2')
        .trim();

    return text.charAt(0).toUpperCase() + text.slice(1);
};

function scalar(value: Json): string {
    if (value === null) {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Sí' : 'No';
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return String(value);
}

const isNumeric = (value: Json) => typeof value === 'number';

function ObjectTable({ rows }: { rows: { [key: string]: Json }[] }) {
    const keys = Array.from(new Set(rows.flatMap((r) => Object.keys(r))));
    const shown = rows.slice(0, MAX_ROWS);

    return (
        <div className="space-y-2">
            <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
                <Table>
                    <TableHeader>
                        <TableRow>
                            {keys.map((k) => (
                                <TableHead
                                    key={k}
                                    className="whitespace-nowrap"
                                >
                                    {humanize(k)}
                                </TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {shown.map((row, i) => (
                            <TableRow key={i}>
                                {keys.map((k) => (
                                    <TableCell
                                        key={k}
                                        className={
                                            isNumeric(row[k] ?? null)
                                                ? 'text-right tabular-nums'
                                                : 'max-w-72 truncate'
                                        }
                                    >
                                        {scalar(row[k] ?? null)}
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <p className="text-xs text-muted-foreground">
                {rows.length} fila(s)
                {rows.length > MAX_ROWS &&
                    `; se muestran las primeras ${MAX_ROWS}`}
                .
            </p>
        </div>
    );
}

export function JsonView({
    value,
    depth = 0,
}: {
    value: Json;
    depth?: number;
}) {
    if (Array.isArray(value)) {
        if (value.length === 0) {
            return (
                <p className="text-sm text-muted-foreground">Sin registros.</p>
            );
        }

        if (value.every(isObject)) {
            return <ObjectTable rows={value} />;
        }

        return <p className="text-sm">{value.map(scalar).join(', ')}</p>;
    }

    if (isObject(value)) {
        const entries = Object.entries(value);
        const flat = entries.filter(
            ([, v]) => !Array.isArray(v) && !isObject(v),
        );
        const nested = entries.filter(
            ([, v]) => Array.isArray(v) || isObject(v),
        );

        return (
            <div className="space-y-4">
                {flat.length > 0 && (
                    <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        {flat.map(([k, v]) => (
                            <div
                                key={k}
                                className="flex justify-between gap-3 border-b py-1"
                            >
                                <dt className="text-muted-foreground">
                                    {humanize(k)}
                                </dt>
                                <dd className="text-right font-medium tabular-nums">
                                    {scalar(v)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
                {nested.map(([k, v]) => (
                    <section key={k} className="space-y-2">
                        <h3
                            className={
                                depth === 0
                                    ? 'text-sm font-semibold'
                                    : 'text-sm font-medium text-muted-foreground'
                            }
                        >
                            {humanize(k)}
                        </h3>
                        <JsonView value={v} depth={depth + 1} />
                    </section>
                ))}
            </div>
        );
    }

    return <p className="text-sm">{scalar(value)}</p>;
}

export type { Json };
