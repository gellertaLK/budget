/** The overview address to return to: its month, its comparison and the tapped category row. */
export function overviewBackUrl(
    month: string,
    compare: string,
    categoryId: number,
): string {
    const query = new URLSearchParams({
        month,
        compare,
        focus: categoryId === 0 ? 'none' : String(categoryId),
    });

    // A query parameter, not a #hash: the server's answer replaces the address and would drop a hash.
    return `/?${query.toString()}`;
}

/** The element id of a category row on the overview; `0` is the uncategorized row. */
export function categoryRowId(categoryId: number): string {
    return `cat-${categoryId === 0 ? 'none' : categoryId}`;
}

/** The category row to bring into view, from the overview's `focus` query parameter; null when absent or invalid. */
export function focusedCategory(search: string): number | null {
    const value = new URLSearchParams(search).get('focus');

    if (value === 'none') {
        return 0;
    }

    return value !== null && /^\d{1,18}$/.test(value) ? Number(value) : null;
}

/** The value itself when it is an in-app overview address, else null: never another page, host or scheme. */
export function safeOverviewBack(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }

    return /^\/(\?[\w=&%.-]*)?$/.test(value) ? value : null;
}
