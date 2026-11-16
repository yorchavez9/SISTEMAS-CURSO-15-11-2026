import { StatusBadge } from '@/components/shared/status-badge';
import type { StatusTone } from '@/components/shared/status-badge';

const statuses: Record<string, { label: string; tone: StatusTone }> = {
    borrador: { label: 'Borrador', tone: 'warning' },
    aprobado: { label: 'Aprobado', tone: 'success' },
    enviada: { label: 'En tránsito', tone: 'info' },
    recibida: { label: 'Recibida', tone: 'success' },
    anulado: { label: 'Anulado', tone: 'neutral' },
    anulada: { label: 'Anulada', tone: 'neutral' },
};

export function InventoryStatusBadge({ status }: { status: string }) {
    const config = statuses[status] ?? {
        label: status,
        tone: 'neutral' as StatusTone,
    };

    return <StatusBadge tone={config.tone}>{config.label}</StatusBadge>;
}
