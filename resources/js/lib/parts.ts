/** The server accepts at most 999 999 999 999 minor units per part. */
const MAX_MINOR = 999_999_999_999;

/** Reads a forint amount as typed ("1 234,5", "-300", "12.30") into minor units, or null when it is not one. */
export function parseForint(input: string): number | null {
    const text = input.replace(/[\s\u00a0]/g, '');
    const match = /^(-)?(\d+)(?:[.,](\d{1,2}))?$/.exec(text);

    if (!match) {
        return null;
    }

    const [, minus, whole, fraction = ''] = match;
    const minor = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));

    if (!Number.isSafeInteger(minor) || minor > MAX_MINOR) {
        return null;
    }

    return minus ? -minor : minor;
}

/** The inverse of parseForint: `123450` becomes `1234,5`. */
export function formatForintInput(minor: number): string {
    const sign = minor < 0 ? '-' : '';
    const abs = Math.abs(minor);
    const whole = Math.floor(abs / 100);
    const fraction = String(abs % 100)
        .padStart(2, '0')
        .replace(/0+$/, '');

    return `${sign}${whole}${fraction ? `,${fraction}` : ''}`;
}

/** What is left of the total once the other parts are taken out. */
export function remainder(total: number, others: number[]): number {
    return others.reduce((left, amount) => left - amount, total);
}

export type UserOption = { id: number; name: string; is_active: boolean };

/** Name of a part's beneficiary, `null` for "közös". Inactive users keep their name. */
export function beneficiaryName(
    id: number | null,
    users: UserOption[],
): string | null {
    if (id === null) {
        return null;
    }

    return users.find((user) => user.id === id)?.name ?? 'ismeretlen';
}
