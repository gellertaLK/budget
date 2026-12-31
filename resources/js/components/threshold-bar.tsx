import { formatHuf } from '@/lib/money';
import { thresholdLevel } from '@/lib/threshold-level';
import type { ThresholdLevel } from '@/lib/threshold-level';
import { cn } from '@/lib/utils';

const FILL: Record<ThresholdLevel, string> = {
    ok: 'bg-primary',
    warning: 'bg-amber-500',
    exceeded: 'bg-destructive',
};

const LABEL: Record<ThresholdLevel, string> = {
    ok: '',
    warning: 'Közel a küszöbhöz',
    exceeded: 'Túllépted',
};

type Props = {
    spent: number;
    amount: number;
    warningPercent: number | null;
    className?: string;
};

/** Spending against a threshold; the amounts are always written out, colour is only a hint. */
export default function ThresholdBar({
    spent,
    amount,
    warningPercent,
    className,
}: Props) {
    const level = thresholdLevel(spent, amount, warningPercent);
    const width = Math.min(100, amount > 0 ? (spent / amount) * 100 : 0);

    return (
        <div className={cn('space-y-1', className)}>
            <div
                role="progressbar"
                aria-label={`${formatHuf(spent)} / ${formatHuf(amount)}`}
                aria-valuemin={0}
                aria-valuemax={amount}
                aria-valuenow={Math.min(spent, amount)}
                className="h-2 w-full overflow-hidden rounded-full bg-muted"
            >
                <div
                    className={cn('h-full rounded-full', FILL[level])}
                    style={{ width: `${width}%` }}
                />
            </div>
            <p className="text-sm tabular-nums">
                {formatHuf(spent)} / {formatHuf(amount)}
                {LABEL[level] && (
                    <span
                        className={cn(
                            'ml-2 font-medium',
                            level === 'exceeded'
                                ? 'text-destructive'
                                : 'text-amber-700 dark:text-amber-400',
                        )}
                    >
                        {LABEL[level]}
                    </span>
                )}
            </p>
        </div>
    );
}
