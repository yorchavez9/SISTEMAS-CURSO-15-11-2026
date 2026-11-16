import { cn } from '@/lib/utils';
import { formatMoney } from '@/lib/money';
import type { CurrencyCode } from '@/lib/money';

export function Money({
    amount,
    currency = 'PEN',
    className,
}: {
    amount: number | string | null | undefined;
    currency?: CurrencyCode;
    className?: string;
}) {
    return (
        <span className={cn('tabular-amount', className)}>
            {formatMoney(amount, currency)}
        </span>
    );
}
