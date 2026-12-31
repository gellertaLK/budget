import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ChevronLeft, ChevronRight, Inbox, TriangleAlert } from 'lucide-react';
import SpendingDonut from '@/components/spending-donut';
import ThresholdBar from '@/components/threshold-bar';
import { formatHuf } from '@/lib/money';
import { delta, donutSlices } from '@/lib/overview';
import { cn } from '@/lib/utils';
import { overview } from '@/routes';
import {
    categoryRowId,
    focusedCategory,
    overviewBackUrl,
} from '@/lib/overview-back';
import { index as transactionsIndex } from '@/routes/transactions';

type Compare = 'prev' | 'year' | 'avg';

type Threshold = {
    scope: 'household' | 'mine';
    amount: number;
    spent: number;
};

type CategoryRow = {
    id: number;
    name: string;
    spent: number;
    baseline: number | null;
    thresholds: Threshold[];
};

type Props = {
    month: string;
    prev_month: string | null;
    next_month: string | null;
    compare: Compare;
    is_complete: boolean;
    is_current: boolean;
    totals: { expense: number; income: number };
    baseline: { available: boolean; months: number };
    categories: CategoryRow[];
    warning_percent: number | null;
};

const SCOPE_LABEL: Record<Threshold['scope'], string> = {
    household: 'Háztartás',
    mine: 'Csak az enyém',
};

function monthLabel(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, 1)).toLocaleDateString('hu-HU', {
        timeZone: 'UTC',
        year: 'numeric',
        month: 'long',
    });
}

function DeltaText({
    spent,
    baseline,
}: {
    spent: number;
    baseline: number | null;
}) {
    const d = delta(spent, baseline);

    if (d.kind === 'na') {
        return <span className="text-muted-foreground">nincs elég adat</span>;
    }

    if (d.kind === 'same') {
        return <span className="text-muted-foreground">= 0</span>;
    }

    const sign = d.kind === 'up' ? '+' : '−';
    const percent =
        d.percent === null ? '' : ` (${sign}${Math.abs(d.percent)}%)`;

    return (
        <span
            className={
                d.kind === 'up'
                    ? 'text-destructive'
                    : 'text-emerald-700 dark:text-emerald-400'
            }
        >
            {d.kind === 'up' ? '▲' : '▼'} {sign}
            {formatHuf(Math.abs(d.amount))}
            {percent}
        </span>
    );
}

export default function Overview({
    month,
    prev_month,
    next_month,
    compare,
    is_complete,
    is_current,
    totals,
    baseline,
    categories,
    warning_percent,
}: Props) {
    const { uncategorizedCount } = usePage().props;
    const highlighted = useReturnedCategory();
    const slices = donutSlices(categories);
    const label = monthLabel(month);
    const stepper =
        'flex size-11 items-center justify-center rounded-md hover:bg-accent';

    return (
        <>
            <Head title="Áttekintés" />
            <div className="mx-auto w-full max-w-3xl min-w-0 space-y-4 p-4">
                <div className="flex items-center justify-between gap-2">
                    {prev_month ? (
                        <Link
                            href={overview({
                                query: { month: prev_month, compare },
                            })}
                            className={stepper}
                            aria-label="Előző hónap"
                        >
                            <ChevronLeft className="size-5" />
                        </Link>
                    ) : (
                        <span className="size-11" />
                    )}
                    <h1 className="text-xl font-semibold tracking-tight">
                        {label}
                    </h1>
                    {next_month ? (
                        <Link
                            href={overview({
                                query: { month: next_month, compare },
                            })}
                            className={stepper}
                            aria-label="Következő hónap"
                        >
                            <ChevronRight className="size-5" />
                        </Link>
                    ) : (
                        <span className="size-11" />
                    )}
                </div>

                {!is_complete && !is_current && (
                    <p className="flex items-start gap-2 rounded-lg border border-amber-500/50 bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-300">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                        hiányos adat: nem minden számla adata van meg erre a
                        hónapra
                    </p>
                )}

                <div className="grid grid-cols-2 gap-3">
                    <div className="rounded-lg border p-3">
                        <div className="text-xs text-muted-foreground">
                            Kiadás
                        </div>
                        <div className="text-lg font-semibold tabular-nums">
                            {formatHuf(totals.expense)}
                        </div>
                    </div>
                    <div className="rounded-lg border p-3">
                        <div className="text-xs text-muted-foreground">
                            Bevétel
                        </div>
                        <div className="text-lg font-semibold tabular-nums">
                            {formatHuf(totals.income)}
                        </div>
                    </div>
                </div>

                <section className="rounded-lg border p-4">
                    {slices.length > 0 ? (
                        <SpendingDonut slices={slices} />
                    ) : (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            Ebben a hónapban nincs kiadás.
                        </p>
                    )}
                </section>

                <section className="rounded-lg border">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b p-3">
                        <h2 className="font-medium">Kategóriák</h2>
                        <label className="flex items-center gap-2 text-sm">
                            <span className="text-muted-foreground">
                                Mihez képest:
                            </span>
                            <select
                                className="h-11 rounded-md border border-input bg-background px-2 text-base shadow-xs sm:h-10 sm:text-sm"
                                value={compare}
                                onChange={(e) =>
                                    router.get(
                                        overview({
                                            query: {
                                                month,
                                                compare: e.target.value,
                                            },
                                        }).url,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <option value="prev">Előző hónap</option>
                                <option value="year">
                                    Tavaly ugyanez a hónap
                                </option>
                                <option value="avg">
                                    {compare === 'avg'
                                        ? `12 havi átlag (${baseline.months} hó)`
                                        : '12 havi átlag'}
                                </option>
                            </select>
                        </label>
                    </div>
                    {categories.length === 0 ? (
                        <p className="p-4 text-sm text-muted-foreground">
                            Nincs megjeleníthető kategória.
                        </p>
                    ) : (
                        <ul>
                            {categories.map((c) => (
                                <li
                                    key={c.id}
                                    id={categoryRowId(c.id)}
                                    className={cn(
                                        'scroll-mt-24 border-b transition-colors duration-700 last:border-b-0',
                                        highlighted === c.id && 'bg-accent',
                                    )}
                                >
                                    <Link
                                        href={transactionsIndex({
                                            query: {
                                                month,
                                                category:
                                                    c.id === 0
                                                        ? 'none'
                                                        : String(c.id),
                                                back: overviewBackUrl(
                                                    month,
                                                    compare,
                                                    c.id,
                                                ),
                                            },
                                        })}
                                        className="block min-h-11 space-y-2 px-3 py-3 hover:bg-accent/50"
                                    >
                                        <div className="flex items-baseline justify-between gap-3">
                                            <span
                                                className={cn(
                                                    'min-w-0 truncate font-medium',
                                                    c.id === 0 &&
                                                        'text-muted-foreground',
                                                )}
                                            >
                                                {c.name}
                                            </span>
                                            <span className="shrink-0 font-semibold tabular-nums">
                                                {formatHuf(c.spent)}
                                            </span>
                                        </div>
                                        <div className="text-right text-xs tabular-nums">
                                            <DeltaText
                                                spent={c.spent}
                                                baseline={c.baseline}
                                            />
                                        </div>
                                        {c.thresholds.map((t) => (
                                            <div
                                                key={t.scope}
                                                className="space-y-0.5"
                                            >
                                                {c.thresholds.length > 1 && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {SCOPE_LABEL[t.scope]}
                                                    </div>
                                                )}
                                                <ThresholdBar
                                                    spent={t.spent}
                                                    amount={t.amount}
                                                    warningPercent={
                                                        warning_percent
                                                    }
                                                />
                                            </div>
                                        ))}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {uncategorizedCount > 0 && (
                    <Link
                        href={transactionsIndex({
                            query: { month: 'all', category: 'none' },
                        })}
                        className="flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm hover:bg-accent/50"
                    >
                        <Inbox className="size-4 text-muted-foreground" />
                        {uncategorizedCount} besorolatlan tétel vár besorolásra
                    </Link>
                )}
            </div>
        </>
    );
}

/**
 * Coming back from the transactions list with `focus=<id>` in the address: scrolls that row into view and
 * returns its id for a short highlight.
 */
function useReturnedCategory(): number | null {
    const [highlighted, setHighlighted] = useState<number | null>(null);

    useEffect(() => {
        const focus = focusedCategory(window.location.search);

        if (focus === null) {
            return;
        }

        const bringIntoView = () =>
            document
                .getElementById(categoryRowId(focus))
                ?.scrollIntoView({ block: 'center' });
        // After Inertia's own scroll reset, which runs once the new page has rendered; once more later for slow phones.
        const scroll = window.setTimeout(bringIntoView, 50);
        const again = window.setTimeout(() => {
            if (window.scrollY === 0) {
                bringIntoView();
            }
        }, 400);
        setHighlighted(focus);
        const fade = window.setTimeout(() => setHighlighted(null), 1500);

        return () => {
            window.clearTimeout(scroll);
            window.clearTimeout(again);
            window.clearTimeout(fade);
        };
    }, []);

    return highlighted;
}
