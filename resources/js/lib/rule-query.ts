export type ListQueryValues = {
    month: string;
    account: string;
    category: string;
    beneficiary: string;
    hidden: boolean;
    rule: string;
    type: string;
    /** The overview address to return to, kept across filter changes. */
    back?: string;
};

/** The query string of the transactions list; empty filters are left out. */
export function buildListQuery(
    values: ListQueryValues,
    isAdmin: boolean,
): Record<string, string> {
    const query: Record<string, string> = { month: values.month };

    if (values.account) {
        query.account = values.account;
    }

    if (values.category) {
        query.category = values.category;
    }

    if (values.beneficiary) {
        query.beneficiary = values.beneficiary;
    }

    if (isAdmin && values.hidden) {
        query.hidden = '1';
    }

    if (values.rule) {
        query.rule = values.rule;
    }

    if (values.type) {
        query.type = values.type;
    }

    if (values.back) {
        query.back = values.back;
    }

    return query;
}

/** The same relative url without its `page` query parameter. */
export function withoutPage(url: string): string {
    const [path, query = ''] = url.split('?', 2);
    const params = new URLSearchParams(query);

    params.delete('page');

    const rest = params.toString();

    return rest ? `${path}?${rest}` : path;
}
