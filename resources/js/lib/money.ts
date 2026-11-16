export type CurrencyCode = 'PEN' | 'USD';

const formatters = new Map<string, Intl.NumberFormat>();

function formatterFor(currency: CurrencyCode): Intl.NumberFormat {
    let formatter = formatters.get(currency);

    if (!formatter) {
        formatter = new Intl.NumberFormat('es-PE', {
            style: 'currency',
            currency,
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
        formatters.set(currency, formatter);
    }

    return formatter;
}

/**
 * Formatea un importe para mostrarlo. Los importes llegan del backend como
 * string decimal (p. ej. "1234.50") para no perder precisión; aquí solo se
 * convierten para presentación, nunca para calcular.
 */
export function formatMoney(
    amount: number | string | null | undefined,
    currency: CurrencyCode = 'PEN',
): string {
    if (amount === null || amount === undefined || amount === '') {
        return '—';
    }

    const value = typeof amount === 'string' ? Number(amount) : amount;

    if (Number.isNaN(value)) {
        return '—';
    }

    return formatterFor(currency).format(value);
}
