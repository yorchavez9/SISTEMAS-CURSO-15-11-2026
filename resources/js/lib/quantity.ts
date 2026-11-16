const formatter = new Intl.NumberFormat('es-PE', { maximumFractionDigits: 4 });

/** Cantidad para mostrar: sin ceros decimales sobrantes (12.5000 → 12.5). */
export function formatQuantity(
    value: string | number | null | undefined,
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return formatter.format(Number(value));
}
