import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/money';
import { centsToString, toScaled } from '@/lib/sale-calculator';

/** Suma del arqueo en céntimos. */
export function countTotal(
    denominations: string[],
    counts: Record<string, string>,
): string {
    const cents = denominations.reduce(
        (carry, d) =>
            carry +
            toScaled(d, 2) *
                BigInt(Math.max(0, Math.floor(Number(counts[d] || 0)))),
        0n,
    );

    return centsToString(cents);
}

/** Arqueo por denominación (billetes y monedas en soles). */
export function DenominationCount({
    denominations,
    counts,
    onChange,
}: {
    denominations: string[];
    counts: Record<string, string>;
    onChange: (counts: Record<string, string>) => void;
}) {
    return (
        <div className="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
            {denominations.map((d) => (
                <label key={d} className="flex items-center gap-2 text-sm">
                    <span className="w-16 shrink-0 text-right text-muted-foreground tabular-nums">
                        {formatMoney(d)}
                    </span>
                    <span className="text-muted-foreground">×</span>
                    <Input
                        type="number"
                        min={0}
                        inputMode="numeric"
                        aria-label={`Cantidad de ${formatMoney(d)}`}
                        value={counts[d] ?? ''}
                        onChange={(e) =>
                            onChange({ ...counts, [d]: e.target.value })
                        }
                        className="h-8 tabular-nums"
                    />
                </label>
            ))}
        </div>
    );
}
