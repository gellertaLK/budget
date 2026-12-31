export type ThresholdLevel = 'ok' | 'warning' | 'exceeded';

/** Where spending stands against a threshold; `warningPercent` null means no early warning. */
export function thresholdLevel(
    spent: number,
    amount: number,
    warningPercent: number | null,
): ThresholdLevel {
    if (spent > amount) {
        return 'exceeded';
    }

    if (warningPercent !== null && spent * 100 >= amount * warningPercent) {
        return 'warning';
    }

    return 'ok';
}
