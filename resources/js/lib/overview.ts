export type Slice = { name: string; value: number };

export type Delta = {
    kind: 'na' | 'same' | 'up' | 'down';
    amount: number;
    percent: number | null;
};

const OTHERS = 'Többi';

/** Donut slices: positive spending only, the largest `maxSlices` on their own, the rest summed into „Többi”. */
export function donutSlices(
    categories: { name: string; spent: number }[],
    maxSlices = 6,
): Slice[] {
    const positive = categories
        .filter((c) => c.spent > 0)
        .sort((a, b) => b.spent - a.spent);
    const slices = positive
        .slice(0, maxSlices)
        .map((c) => ({ name: c.name, value: c.spent }));
    const rest = positive.slice(maxSlices).reduce((sum, c) => sum + c.spent, 0);

    return rest > 0 ? [...slices, { name: OTHERS, value: rest }] : slices;
}

/** The change against the baseline; no percent against a zero baseline. */
export function delta(spent: number, baseline: number | null): Delta {
    if (baseline === null) {
        return { kind: 'na', amount: 0, percent: null };
    }

    const amount = spent - baseline;
    const kind = amount > 0 ? 'up' : amount < 0 ? 'down' : 'same';
    const percent =
        baseline === 0 ? null : Math.round((amount / Math.abs(baseline)) * 100);

    return { kind, amount, percent };
}
