import { StatusBadge } from '@/components/shared/status-badge';
import type { StatusTone } from '@/components/shared/status-badge';
import type { PaymentStatusValue, SaleStatusValue } from '@/types';

const payment: Record<PaymentStatusValue, { label: string; tone: StatusTone }> =
    {
        pagada: { label: 'Pagada', tone: 'success' },
        parcial: { label: 'Pago parcial', tone: 'warning' },
        pendiente: { label: 'Por cobrar', tone: 'warning' },
    };

export function PaymentStatusBadge({ status }: { status: PaymentStatusValue }) {
    const config = payment[status];

    return <StatusBadge tone={config.tone}>{config.label}</StatusBadge>;
}

export function SaleStatusBadge({
    status,
    paymentStatus,
}: {
    status: SaleStatusValue;
    paymentStatus: PaymentStatusValue;
}) {
    if (status === 'anulada') {
        return <StatusBadge tone="danger">Anulada</StatusBadge>;
    }

    return <PaymentStatusBadge status={paymentStatus} />;
}

const documentStatus: Record<string, { label: string; tone: StatusTone }> = {
    por_emitir: { label: 'Por emitir', tone: 'neutral' },
    en_proceso: { label: 'Emitiendo', tone: 'info' },
    emitido: { label: 'Emitido', tone: 'success' },
    con_error: { label: 'Comprobante con error', tone: 'danger' },
    anulado: { label: 'Comprobante anulado', tone: 'neutral' },
    no_aplica: { label: 'Interno', tone: 'neutral' },
};

export function DocumentStatusBadge({ status }: { status: string }) {
    const config = documentStatus[status] ?? {
        label: status,
        tone: 'neutral' as StatusTone,
    };

    return <StatusBadge tone={config.tone}>{config.label}</StatusBadge>;
}
