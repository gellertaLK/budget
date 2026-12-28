const hufFormat = new Intl.NumberFormat('hu-HU', {
    style: 'currency',
    currency: 'HUF',
    maximumFractionDigits: 0,
});

/** Formats a HUF amount given in fillér, e.g. `241 300 Ft`. */
export function formatHuf(minor: number): string {
    return hufFormat.format(minor / 100);
}

/** Formats an amount in minor units (cents) in the given currency, e.g. `-10,50 €`. */
export function formatMoney(minor: number, currency: string): string {
    if (currency === 'HUF') {
        return formatHuf(minor);
    }

    return new Intl.NumberFormat('hu-HU', {
        style: 'currency',
        currency,
        currencyDisplay: 'narrowSymbol',
    }).format(minor / 100);
}
