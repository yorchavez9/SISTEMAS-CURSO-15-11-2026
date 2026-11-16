import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export type StatusTone = 'neutral' | 'success' | 'warning' | 'danger' | 'info';

const toneClasses: Record<StatusTone, string> = {
    neutral: 'border-transparent bg-secondary text-secondary-foreground',
    success: 'border-transparent bg-success/15 text-success',
    warning:
        'border-transparent bg-warning/20 text-warning-foreground dark:text-warning',
    danger: 'border-transparent bg-destructive/15 text-destructive dark:text-destructive-foreground',
    info: 'border-transparent bg-info/15 text-info',
};

export function StatusBadge({
    tone = 'neutral',
    children,
    className,
}: {
    tone?: StatusTone;
    children: ReactNode;
    className?: string;
}) {
    return (
        <Badge variant="outline" className={cn(toneClasses[tone], className)}>
            {children}
        </Badge>
    );
}

export type SunatStatus = 'pendiente' | 'enviado' | 'aceptado' | 'rechazado';

const sunatStatus: Record<SunatStatus, { label: string; tone: StatusTone }> = {
    pendiente: { label: 'Pendiente', tone: 'warning' },
    enviado: { label: 'Enviado', tone: 'info' },
    aceptado: { label: 'Aceptado', tone: 'success' },
    rechazado: { label: 'Rechazado', tone: 'danger' },
};

export function SunatStatusBadge({ status }: { status: SunatStatus }) {
    const config = sunatStatus[status];

    return <StatusBadge tone={config.tone}>{config.label}</StatusBadge>;
}
