import { format, formatDistanceToNow, parseISO } from 'date-fns';
import { es } from 'date-fns/locale';

/** 13/11/2026 20:45 */
export function formatDateTime(value: string | null | undefined): string {
    return value
        ? format(parseISO(value), 'dd/MM/yyyy HH:mm', { locale: es })
        : '—';
}

/** «hace 3 horas» */
export function formatRelative(value: string | null | undefined): string {
    return value
        ? formatDistanceToNow(parseISO(value), { addSuffix: true, locale: es })
        : '—';
}
