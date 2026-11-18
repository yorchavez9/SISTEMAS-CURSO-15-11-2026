import { usePoll } from '@inertiajs/react';
import { Download, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';
import { StatusBadge } from '@/components/shared/status-badge';
import type { StatusTone } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/dates';
import reports from '@/routes/reports';

export type ReportExportRow = {
    uuid: string;
    report: string;
    format: string;
    status: 'pendiente' | 'procesando' | 'listo' | 'error';
    rows: number | null;
    size: number | null;
    error: string | null;
    created_at: string | null;
};

const tone: Record<ReportExportRow['status'], StatusTone> = {
    pendiente: 'neutral',
    procesando: 'info',
    listo: 'success',
    error: 'danger',
};

const label: Record<ReportExportRow['status'], string> = {
    pendiente: 'En cola',
    procesando: 'Generando',
    listo: 'Listo',
    error: 'Error',
};

const size = (bytes: number | null) =>
    bytes === null
        ? ''
        : bytes < 1024 * 1024
          ? `${Math.max(1, Math.round(bytes / 1024))} KB`
          : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

/**
 * Exportaciones del usuario. Mientras alguna está en cola o generándose, la
 * lista se refresca sola cada pocos segundos.
 */
export function ExportsList({
    exports,
    showReport = false,
}: {
    exports: ReportExportRow[];
    showReport?: boolean;
}) {
    const busy = exports.some(
        (e) => e.status === 'pendiente' || e.status === 'procesando',
    );
    const { start, stop } = usePoll(
        3000,
        { only: ['exports'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (busy) {
            start();
        } else {
            stop();
        }

        return () => stop();
    }, [busy, start, stop]);

    if (exports.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Aún no has exportado {showReport ? 'reportes' : 'este reporte'}.
            </p>
        );
    }

    return (
        <div className="overflow-x-auto rounded-xl bg-card shadow-soft">
            <Table>
                <TableHeader>
                    <TableRow>
                        {showReport && <TableHead>Reporte</TableHead>}
                        <TableHead>Pedido</TableHead>
                        <TableHead>Formato</TableHead>
                        <TableHead>Estado</TableHead>
                        <TableHead className="text-right">Filas</TableHead>
                        <TableHead className="w-32" />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {exports.map((e) => (
                        <TableRow key={e.uuid}>
                            {showReport && <TableCell>{e.report}</TableCell>}
                            <TableCell className="text-sm">
                                {formatDateTime(e.created_at)}
                            </TableCell>
                            <TableCell className="uppercase">
                                {e.format}
                            </TableCell>
                            <TableCell>
                                <StatusBadge tone={tone[e.status]}>
                                    {(e.status === 'pendiente' ||
                                        e.status === 'procesando') && (
                                        <LoaderCircle
                                            className="size-3 animate-spin"
                                            aria-hidden
                                        />
                                    )}
                                    {label[e.status]}
                                </StatusBadge>
                                {e.error && (
                                    <div className="mt-1 max-w-80 text-xs text-muted-foreground">
                                        {e.error}
                                    </div>
                                )}
                            </TableCell>
                            <TableCell className="text-right tabular-nums">
                                {e.rows ?? ''}
                                {e.size !== null && (
                                    <div className="text-xs text-muted-foreground">
                                        {size(e.size)}
                                    </div>
                                )}
                            </TableCell>
                            <TableCell className="text-right">
                                {e.status === 'listo' && (
                                    <Button asChild size="sm" variant="outline">
                                        <a href={reports.download.url(e.uuid)}>
                                            <Download /> Descargar
                                        </a>
                                    </Button>
                                )}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
