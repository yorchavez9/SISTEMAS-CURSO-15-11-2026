import { StatusBadge } from '@/components/shared/status-badge';
import type { StatusTone } from '@/components/shared/status-badge';

const tones: Record<string, StatusTone> = {
    por_emitir: 'neutral',
    enviando: 'info',
    registrado: 'info',
    aceptado: 'success',
    rechazado: 'danger',
    error_validacion: 'danger',
    incierto: 'warning',
    requiere_revision: 'warning',
    anulado: 'neutral',
};

export function ElectronicStatusBadge({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    return <StatusBadge tone={tones[status] ?? 'neutral'}>{label}</StatusBadge>;
}
