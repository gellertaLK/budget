import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, Eye, EyeOff, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import RuleSummary from '@/components/rule-summary';
import TransactionEditor, {
    type CategoryOption,
    type EditorRow,
} from '@/components/transaction-editor';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format-date';
import { formatHuf, formatMoney } from '@/lib/money';
import { beneficiaryName, type UserOption } from '@/lib/parts';
import { safeOverviewBack } from '@/lib/overview-back';
import { buildListQuery, withoutPage } from '@/lib/rule-query';
import { RULE_MATCH_LABEL, ruleBreakdown } from '@/lib/rule-text';
import type { Rule, RuleMatchStatus } from '@/lib/rule-text';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/admin/rules';
import { hide, index } from '@/routes/transactions';

type AccountOption = { public_id: string; name: string; owner_name: string };

type Row = EditorRow & {
    amount_minor: number;
    currency: string;
    // Only the admin gets this one (`hideable` comes with EditorRow).
    is_hidden?: boolean;
    // Only with the rule filter on, for the admin.
    rule_match?: { status: RuleMatchStatus; other_rule_id: number | null };
};

type RuleFilter = {
    rule: Rule;
    total: number;
    counts: Partial<Record<RuleMatchStatus, number>>;
};

type Page = {
    data: Row[];
    prev_page_url: string | null;
    next_page_url: string | null;
    current_page: number;
    last_page: number;
};

type Filters = {
    category: string;
    beneficiary: string;
    hidden: boolean;
    rule?: string;
    type: '' | 'expense' | 'income' | 'transfer';
};

type Props = {
    month: string;
    months: string[];
    account: string | null;
    filters: Filters;
    rule_filter?: RuleFilter | null;
    accounts: AccountOption[];
    categories: CategoryOption[];
    users: UserOption[];
    transactions: Page;
    totals: { spending_huf_minor: number; income_huf_minor: number };
};

const selectClass =
    'h-11 w-full min-w-0 rounded-md border border-input bg-background px-3 text-base shadow-xs sm:h-10 sm:text-sm';

function monthLabel(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, 1)).toLocaleDateString('hu-HU', {
        timeZone: 'UTC',
        year: 'numeric',
        month: 'long',
    });
}

function TransactionItem({
    row,
    users,
    onOpen,
}: {
    row: Row;
    users: UserOption[];
    onOpen: () => void;
}) {
    const title = row.counterparty_name || row.description || '-';
    const hidden = row.is_hidden === true;

    const match = row.rule_match;

    return (
        <li
            className={cn(
                'flex items-start gap-3 border-b px-4 py-3',
                hidden && 'opacity-50',
            )}
        >
            <div className="min-w-0 flex-1">
                <button
                    type="button"
                    className="flex min-h-11 w-full min-w-0 items-start gap-3 text-left"
                    onClick={onOpen}
                >
                    <div className="min-w-0 flex-1">
                        <div className="truncate font-medium">{title}</div>
                        <div className="text-xs text-muted-foreground">
                            {formatDate(row.booked_on)} · {row.account_name}
                        </div>
                        <div className="mt-1 space-y-0.5 text-xs">
                            {row.parts.map((part, index) => {
                                const who = beneficiaryName(
                                    part.beneficiary_user_id,
                                    users,
                                );

                                return (
                                    <div
                                        key={index}
                                        className="flex flex-wrap items-center gap-1"
                                    >
                                        <span
                                            className={
                                                part.category_name
                                                    ? ''
                                                    : 'text-muted-foreground'
                                            }
                                        >
                                            {part.category_name ??
                                                'Besorolatlan'}
                                        </span>
                                        {part.auto && (
                                            <Badge variant="outline">
                                                auto
                                            </Badge>
                                        )}
                                        {who && (
                                            <span className="text-muted-foreground">
                                                · {who}
                                            </span>
                                        )}
                                        {row.parts.length > 1 && (
                                            <span className="text-muted-foreground tabular-nums">
                                                ·{' '}
                                                {formatHuf(
                                                    part.amount_huf_minor,
                                                )}
                                            </span>
                                        )}
                                    </div>
                                );
                            })}
                            {hidden && (
                                <Badge variant="secondary">Rejtett</Badge>
                            )}
                        </div>
                    </div>
                    <div className="shrink-0 text-right">
                        <div
                            className={cn(
                                'font-medium tabular-nums',
                                row.amount_huf_minor > 0 && 'text-green-600',
                            )}
                        >
                            {formatHuf(row.amount_huf_minor)}
                        </div>
                        {row.currency !== 'HUF' && (
                            <div className="text-xs text-muted-foreground tabular-nums">
                                {formatMoney(row.amount_minor, row.currency)}
                            </div>
                        )}
                    </div>
                </button>
                {match && (
                    <div className="pt-1">
                        {match.status === 'other_rule' &&
                        match.other_rule_id !== null ? (
                            <Link
                                className="inline-flex min-h-11 items-center sm:min-h-0"
                                href={index({
                                    query: {
                                        rule: match.other_rule_id,
                                        month: 'all',
                                    },
                                })}
                            >
                                <Badge variant="outline">
                                    {RULE_MATCH_LABEL[match.status]}
                                </Badge>
                            </Link>
                        ) : (
                            <Badge variant="outline">
                                {RULE_MATCH_LABEL[match.status]}
                            </Badge>
                        )}
                    </div>
                )}
            </div>
            {row.hideable && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11 shrink-0"
                    aria-label={hidden ? 'Megjelenítés' : 'Elrejtés'}
                    title={hidden ? 'Megjelenítés' : 'Elrejtés'}
                    onClick={() =>
                        router.patch(
                            hide(row.public_id).url,
                            { hidden: !hidden },
                            { preserveScroll: true },
                        )
                    }
                >
                    {hidden ? <Eye /> : <EyeOff />}
                </Button>
            )}
        </li>
    );
}

export default function Transactions({
    month,
    months,
    account,
    filters,
    rule_filter: ruleFilter = null,
    accounts,
    categories,
    users,
    transactions,
    totals,
}: Props) {
    const page = usePage();
    const isAdmin = page.props.auth.user.is_admin;
    const [openId, setOpenId] = useState<string | null>(null);
    // Looked up in the current page data, so a saved row reopens with what the server stored.
    const openRow =
        transactions.data.find((r) => r.public_id === openId) ?? null;

    const activeFilters =
        filters.category !== '' ||
        filters.beneficiary !== '' ||
        filters.type !== '' ||
        filters.hidden;
    const [filtersOpen, setFiltersOpen] = useState(activeFilters);

    const back = safeOverviewBack(
        new URLSearchParams(page.url.split('?', 2)[1] ?? '').get('back'),
    );

    const go = (
        next: Partial<{
            month: string;
            account: string;
            category: string;
            beneficiary: string;
            hidden: boolean;
            rule: string;
            type: string;
        }>,
    ) => {
        const values = {
            month,
            account: account ?? '',
            category: filters.category,
            beneficiary: filters.beneficiary,
            hidden: filters.hidden,
            rule: filters.rule ?? '',
            type: filters.type,
            back: back ?? undefined,
            ...next,
        };

        router.get(index().url, buildListQuery(values, isAdmin));
    };

    return (
        <>
            <Head title="Tételek" />
            <div className="mx-auto w-full max-w-3xl min-w-0">
                <div className="space-y-4 p-4">
                    {back !== null && (
                        <Link
                            href={back}
                            className="-mb-2 inline-flex min-h-11 items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ChevronLeft className="size-4" />
                            Vissza az Áttekintéshez
                        </Link>
                    )}
                    <Heading title="Tételek" />
                    {ruleFilter && (
                        <div className="space-y-3 rounded-lg border p-3 text-sm">
                            <div className="space-y-1">
                                <RuleSummary
                                    rule={ruleFilter.rule}
                                    prefix="Szabály: "
                                />
                                <p className="text-muted-foreground">
                                    Összesen {ruleFilter.total} tétel illik rá
                                    {Object.keys(ruleFilter.counts).some(
                                        (status) => status !== 'this_rule',
                                    ) &&
                                        ` · ${ruleBreakdown(ruleFilter.counts)}`}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    className="h-11 sm:h-10"
                                    asChild
                                >
                                    <Link
                                        href={edit(ruleFilter.rule.id, {
                                            query: {
                                                back: withoutPage(page.url),
                                            },
                                        })}
                                    >
                                        Szabály szerkesztése
                                    </Link>
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-11 sm:h-10"
                                    onClick={() => go({ rule: '' })}
                                >
                                    Szűrő törlése
                                </Button>
                            </div>
                        </div>
                    )}
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <select
                            aria-label="Hónap"
                            className={selectClass}
                            value={month}
                            onChange={(e) => go({ month: e.target.value })}
                        >
                            <option value="all">Összes hónap</option>
                            {months.map((value) => (
                                <option key={value} value={value}>
                                    {monthLabel(value)}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Számla"
                            className={selectClass}
                            value={account ?? ''}
                            onChange={(e) =>
                                go({
                                    account: e.target.value,
                                })
                            }
                        >
                            <option value="">Minden számla</option>
                            {accounts.map((option) => (
                                <option
                                    key={option.public_id}
                                    value={option.public_id}
                                >
                                    {option.name} ({option.owner_name})
                                </option>
                            ))}
                        </select>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11 sm:h-10"
                            aria-expanded={filtersOpen}
                            onClick={() => setFiltersOpen((open) => !open)}
                        >
                            <SlidersHorizontal />
                            Szűrők{activeFilters ? ' •' : ''}
                        </Button>
                    </div>
                    {filtersOpen && (
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <select
                                aria-label="Kategória"
                                className={selectClass}
                                value={filters.category}
                                onChange={(e) =>
                                    go({ category: e.target.value })
                                }
                            >
                                <option value="">Minden kategória</option>
                                <option value="none">Besorolatlan</option>
                                {categories.map((parent) => (
                                    <optgroup
                                        key={parent.id}
                                        label={parent.name}
                                    >
                                        <option value={parent.id}>
                                            {parent.name} (összes)
                                        </option>
                                        {parent.children.map((child) => (
                                            <option
                                                key={child.id}
                                                value={child.id}
                                            >
                                                {child.name}
                                            </option>
                                        ))}
                                    </optgroup>
                                ))}
                            </select>
                            <select
                                aria-label="Kié"
                                className={selectClass}
                                value={filters.beneficiary}
                                onChange={(e) =>
                                    go({ beneficiary: e.target.value })
                                }
                            >
                                <option value="">Bárki</option>
                                <option value="shared">Közös</option>
                                {users.map((user) => (
                                    <option key={user.id} value={user.id}>
                                        {user.name}
                                    </option>
                                ))}
                            </select>
                            <select
                                aria-label="Típus"
                                className={selectClass}
                                value={filters.type}
                                onChange={(e) => go({ type: e.target.value })}
                            >
                                <option value="">Mind</option>
                                <option value="expense">Csak kiadások</option>
                                <option value="income">Csak bevételek</option>
                                <option value="transfer">
                                    Csak átvezetések
                                </option>
                            </select>
                            {isAdmin && (
                                <label className="flex min-h-11 items-center gap-2 text-sm sm:min-h-10">
                                    <input
                                        type="checkbox"
                                        className="size-5"
                                        checked={filters.hidden}
                                        onChange={(e) =>
                                            go({ hidden: e.target.checked })
                                        }
                                    />
                                    Rejtettek
                                </label>
                            )}
                        </div>
                    )}
                    <p className="text-sm">
                        {month === 'all'
                            ? 'Kiadás összesen:'
                            : 'Kiadás ebben a hónapban:'}{' '}
                        <strong className="tabular-nums">
                            {formatHuf(totals.spending_huf_minor)}
                        </strong>
                    </p>
                    <p className="text-sm">
                        {month === 'all'
                            ? 'Bevétel összesen:'
                            : 'Bevétel ebben a hónapban:'}{' '}
                        <strong className="tabular-nums">
                            {formatHuf(totals.income_huf_minor)}
                        </strong>
                    </p>
                </div>

                {transactions.data.length === 0 ? (
                    <p className="p-4 text-sm text-muted-foreground">
                        Nincs tétel.
                    </p>
                ) : (
                    <ul className="border-t">
                        {transactions.data.map((row) => (
                            <TransactionItem
                                key={row.public_id}
                                row={row}
                                users={users}
                                onOpen={() => setOpenId(row.public_id)}
                            />
                        ))}
                    </ul>
                )}

                {transactions.last_page > 1 && (
                    <div className="flex items-center justify-between p-4 text-sm">
                        {transactions.prev_page_url ? (
                            <Link
                                className="flex min-h-11 items-center px-3"
                                href={transactions.prev_page_url}
                            >
                                Előző
                            </Link>
                        ) : (
                            <span />
                        )}
                        <span className="text-muted-foreground">
                            {transactions.current_page} /{' '}
                            {transactions.last_page}
                        </span>
                        {transactions.next_page_url ? (
                            <Link
                                className="flex min-h-11 items-center px-3"
                                href={transactions.next_page_url}
                            >
                                Következő
                            </Link>
                        ) : (
                            <span />
                        )}
                    </div>
                )}
            </div>
            <TransactionEditor
                row={openRow}
                categories={categories}
                users={users}
                isAdmin={isAdmin}
                onClose={() => setOpenId(null)}
            />
        </>
    );
}
