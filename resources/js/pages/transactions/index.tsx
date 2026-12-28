import { Head, Link, router } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format-date';
import { formatHuf, formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { hide, index } from '@/routes/transactions';

type AccountOption = { id: number; name: string; owner_name: string };

type Row = {
    // Only the admin gets an id (he needs it to hide); member rows carry none.
    id?: number;
    booked_on: string;
    account_name: string;
    counterparty_name: string | null;
    description: string | null;
    amount_huf_minor: number;
    amount_minor: number;
    currency: string;
    category_name: string | null;
    // Only the admin gets these two.
    is_hidden?: boolean;
    hideable?: boolean;
};

type Page = {
    data: Row[];
    prev_page_url: string | null;
    next_page_url: string | null;
    current_page: number;
    last_page: number;
};

type Props = {
    month: string;
    months: string[];
    accountId: number | null;
    accounts: AccountOption[];
    transactions: Page;
    totals: { spending_huf_minor: number };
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

function TransactionItem({ row }: { row: Row }) {
    const title = row.counterparty_name || row.description || '-';
    const hidden = row.is_hidden === true;
    const id = row.id;

    return (
        <li
            className={cn(
                'flex items-start gap-3 border-b px-4 py-3',
                hidden && 'opacity-50',
            )}
        >
            <div className="min-w-0 flex-1">
                <div className="truncate font-medium">{title}</div>
                <div className="text-xs text-muted-foreground">
                    {formatDate(row.booked_on)} · {row.account_name}
                </div>
                <div className="mt-1 flex flex-wrap items-center gap-1 text-xs">
                    <span
                        className={
                            row.category_name ? '' : 'text-muted-foreground'
                        }
                    >
                        {row.category_name ?? 'Besorolatlan'}
                    </span>
                    {hidden && <Badge variant="secondary">Rejtett</Badge>}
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
            {row.hideable && id !== undefined && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11 shrink-0"
                    aria-label={hidden ? 'Megjelenítés' : 'Elrejtés'}
                    title={hidden ? 'Megjelenítés' : 'Elrejtés'}
                    onClick={() =>
                        router.patch(
                            hide(id).url,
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
    accountId,
    accounts,
    transactions,
    totals,
}: Props) {
    const go = (next: { month?: string; account?: string }) => {
        const query: Record<string, string> = {
            month: next.month ?? month,
        };
        const account = next.account ?? (accountId ? String(accountId) : '');

        if (account) {
            query.account = account;
        }

        router.get(index().url, query);
    };

    return (
        <>
            <Head title="Tételek" />
            <div className="mx-auto w-full max-w-3xl min-w-0">
                <div className="space-y-4 p-4">
                    <Heading title="Tételek" />
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <select
                            aria-label="Hónap"
                            className={selectClass}
                            value={month}
                            onChange={(e) => go({ month: e.target.value })}
                        >
                            {months.map((value) => (
                                <option key={value} value={value}>
                                    {monthLabel(value)}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Számla"
                            className={selectClass}
                            value={accountId ? String(accountId) : ''}
                            onChange={(e) =>
                                go({
                                    account: e.target.value,
                                })
                            }
                        >
                            <option value="">Minden számla</option>
                            {accounts.map((account) => (
                                <option key={account.id} value={account.id}>
                                    {account.name} ({account.owner_name})
                                </option>
                            ))}
                        </select>
                    </div>
                    <p className="text-sm">
                        Kiadás ebben a hónapban:{' '}
                        <strong className="tabular-nums">
                            {formatHuf(totals.spending_huf_minor)}
                        </strong>
                    </p>
                </div>

                {transactions.data.length === 0 ? (
                    <p className="p-4 text-sm text-muted-foreground">
                        Ebben a hónapban nincs tétel.
                    </p>
                ) : (
                    <ul className="border-t">
                        {transactions.data.map((row, index) => (
                            <TransactionItem
                                key={`${row.booked_on}-${index}`}
                                row={row}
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
        </>
    );
}
