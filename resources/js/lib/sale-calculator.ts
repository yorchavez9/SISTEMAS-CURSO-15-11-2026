/**
 * Espejo de App\Domain\Sales\Support\SaleCalculator para MOSTRAR totales
 * en el POS. El backend recalcula y es el que vale. Se calcula con enteros
 * (BigInt) a escala fija para coincidir al céntimo con brick/math:
 * cantidades a 4 decimales, precios a 6 e importes en céntimos.
 */

export type Affectation = '10' | '17' | '20' | '30' | '40';

export type CalcLineInput = {
    quantity: string;
    unitPrice: string;
    discount?: string | null;
    affectation: Affectation;
    icbper?: boolean;
};

export type CalcLine = {
    gross: string;
    discount: string;
    base: string;
    igv: string;
    icbper: string;
    total: string;
};

export type CalcResult = {
    lines: CalcLine[];
    opGravadas: string;
    opExoneradas: string;
    opInafectas: string;
    opExportacion: string;
    globalDiscount: string;
    totalDiscount: string;
    igv: string;
    icbper: string;
    total: string;
    error: string | null;
};

/** Convierte un decimal en texto a entero escalado (redondeo half-up). */
export function toScaled(
    value: string | number | null | undefined,
    scale: number,
): bigint {
    const text = String(value ?? '').trim();

    if (
        !/^-?\d*(\.\d*)?$/.test(text) ||
        text === '' ||
        text === '-' ||
        text === '.'
    ) {
        return 0n;
    }

    const negative = text.startsWith('-');
    const [intPart, fracPart = ''] = text.replace('-', '').split('.');
    const padded = (fracPart + '0'.repeat(scale + 1)).slice(0, scale + 1);
    let units = BigInt((intPart || '0') + padded.slice(0, scale));

    if (Number(padded[scale]) >= 5) {
        units += 1n;
    }

    return negative ? -units : units;
}

/** División entera con redondeo half-up (lejos de cero). */
export function divRound(numerator: bigint, denominator: bigint): bigint {
    const negative = numerator < 0n !== denominator < 0n;
    const n = numerator < 0n ? -numerator : numerator;
    const d = denominator < 0n ? -denominator : denominator;
    const result = (2n * n + d) / (2n * d);

    return negative ? -result : result;
}

/** Céntimos → "1234.50". */
export function centsToString(cents: bigint): string {
    const negative = cents < 0n;
    const abs = negative ? -cents : cents;
    const units = abs / 100n;
    const rest = (abs % 100n).toString().padStart(2, '0');

    return `${negative ? '-' : ''}${units}.${rest}`;
}

const pow10 = (n: number): bigint => 10n ** BigInt(n);

export function calculateSale(
    igvRatePercent: string,
    icbperAmount: string,
    lines: CalcLineInput[],
    globalDiscount = '0',
    ivapRatePercent = '4',
): CalcResult {
    const rate6 = divRound(toScaled(igvRatePercent, 6), 100n);
    const ivapRate6 = divRound(toScaled(ivapRatePercent, 6), 100n);
    const icbper2 = toScaled(icbperAmount, 2);
    const global = toScaled(globalDiscount, 2);
    let error: string | null = null;

    const prepared = lines.map((line, index) => {
        const qty4 = toScaled(line.quantity, 4);
        const price6 = toScaled(line.unitPrice, 6);
        const discount = toScaled(line.discount ?? '0', 2);
        const product10 = qty4 * price6; // escala 10
        const gross = divRound(product10, pow10(8));

        if (qty4 <= 0n && !error) {
            error = `La cantidad de la línea ${index + 1} debe ser mayor que cero.`;
        }

        if (discount > gross && !error) {
            error = `El descuento de la línea ${index + 1} supera su importe.`;
        }

        return {
            line,
            qty4,
            product10,
            discount,
            gross,
            net: gross - discount,
        };
    });

    const sumNet = prepared.reduce((carry, p) => carry + p.net, 0n);

    if (global < 0n && !error) {
        error = 'El descuento global no puede ser negativo.';
    }

    if (global > sumNet && !error) {
        error = 'El descuento global supera el importe de la venta.';
    }

    // Prorrateo del descuento global (el residuo a la última línea con importe).
    const shares = prepared.map(() => 0n);

    if (global > 0n && sumNet > 0n) {
        const last = prepared.reduce((acc, p, i) => (p.net > 0n ? i : acc), -1);
        let assigned = 0n;

        prepared.forEach((p, i) => {
            if (i > last) {
                return;
            }

            if (i === last) {
                shares[i] = global - assigned;

                return;
            }

            shares[i] = divRound(global * p.net, sumNet);
            assigned += shares[i];
        });
    }

    const totals = {
        grav: 0n,
        exo: 0n,
        ina: 0n,
        exp: 0n,
        igv: 0n,
        icbper: 0n,
        total: 0n,
        discount: 0n,
    };

    const calculated = prepared.map((p, i): CalcLine => {
        const discount = p.discount + shares[i];
        const charged = divRound(p.product10 - discount * pow10(8), pow10(8));
        const taxed =
            p.line.affectation === '10' || p.line.affectation === '17';
        let base = charged;
        let igv = 0n;

        if (taxed) {
            const divisor6 =
                1000000n + (p.line.affectation === '17' ? ivapRate6 : rate6);
            base = divRound(charged * 1000000n, divisor6);
            igv = charged - base;
        }

        const icbper = p.line.icbper
            ? divRound(p.qty4 * icbper2, pow10(4))
            : 0n;
        const total = base + igv + icbper;

        if (taxed) {
            totals.grav += base;
        } else if (p.line.affectation === '20') {
            totals.exo += base;
        } else if (p.line.affectation === '30') {
            totals.ina += base;
        } else {
            totals.exp += base;
        }

        totals.igv += igv;
        totals.icbper += icbper;
        totals.total += total;
        totals.discount += discount;

        return {
            gross: centsToString(p.gross),
            discount: centsToString(discount),
            base: centsToString(base),
            igv: centsToString(igv),
            icbper: centsToString(icbper),
            total: centsToString(total),
        };
    });

    return {
        lines: calculated,
        opGravadas: centsToString(totals.grav),
        opExoneradas: centsToString(totals.exo),
        opInafectas: centsToString(totals.ina),
        opExportacion: centsToString(totals.exp),
        globalDiscount: centsToString(global),
        totalDiscount: centsToString(totals.discount),
        igv: centsToString(totals.igv),
        icbper: centsToString(totals.icbper),
        total: centsToString(totals.total),
        error,
    };
}
