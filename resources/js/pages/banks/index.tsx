import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format-date';
import { update } from '@/routes/accounts';
import { create as importStatement } from '@/routes/admin/statements';
import { store } from '@/routes/banks';

type Status = 'active' | 'expired' | 'revoked';

type AccountRow = {
    public_id: string;
    name: string;
    iban_last4: string | null;
    currency: string;
    is_tracked: boolean;
    is_hidden?: boolean;
    can_import_statement: boolean;
};

type Connection = {
    public_id: string;
    aspsp_name: string;
    aspsp_country: string;
    status: Status;
    valid_until: string | null;
    last_synced_at: string | null;
    accounts: AccountRow[];
};

type OtherConnection = {
    owner_name: string;
    aspsp_name: string;
    status: Status;
    valid_until: string | null;
    last_synced_at: string | null;
};

type Bank = { name: string; country: string };

type Props = {
    connections: Connection[];
    otherConnections?: OtherConnection[];
    banks: Bank[];
    banksUnavailable: boolean;
};

const STATUS_LABEL: Record<Status, string> = {
    active: 'Aktív',
    expired: 'Lejárt',
    revoked: 'Visszavont',
};

function StatusBadge({ status }: { status: Status }) {
    return (
        <Badge variant={status === 'active' ? 'secondary' : 'destructive'}>
            {STATUS_LABEL[status]}
        </Badge>
    );
}

function link(
    name: string,
    country: string,
    onError?: (errors: Record<string, string>) => void,
) {
    router.post(
        store().url,
        { aspsp_name: name, aspsp_country: country },
        { onError },
    );
}

function AccountItem({ account }: { account: AccountRow }) {
    const [name, setName] = useState(account.name);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const isAdminView = account.is_hidden !== undefined;

    // Toggles send the persisted name; only the name field itself saves a rename.
    function save(
        changes: Partial<{ is_tracked: boolean; is_hidden: boolean }> = {},
        withName = false,
    ) {
        router.patch(
            update(account.public_id).url,
            {
                name: withName ? name : account.name,
                is_tracked: account.is_tracked,
                ...(isAdminView ? { is_hidden: account.is_hidden } : {}),
                ...changes,
            },
            {
                preserveScroll: true,
                onSuccess: () => setErrors({}),
                onError: setErrors,
            },
        );
    }

    return (
        <li className="space-y-3 rounded-lg border p-3">
            <div className="flex flex-wrap items-end gap-2">
                <div className="min-w-48 flex-1 space-y-1">
                    <Label htmlFor={`account-${account.public_id}`}>Név</Label>
                    <Input
                        id={`account-${account.public_id}`}
                        value={name}
                        maxLength={60}
                        onChange={(event) => setName(event.target.value)}
                        onBlur={() =>
                            name.trim() !== '' &&
                            name !== account.name &&
                            save({}, true)
                        }
                    />
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    disabled={name.trim() === '' || name === account.name}
                    onClick={() => save({}, true)}
                >
                    Mentés
                </Button>
            </div>
            <InputError message={errors.name} />
            <p className="text-xs text-muted-foreground">
                {account.iban_last4 ? `…${account.iban_last4} · ` : ''}
                {account.currency}
            </p>
            <div className="flex flex-wrap gap-6">
                <div className="flex items-center gap-2">
                    <Checkbox
                        id={`tracked-${account.public_id}`}
                        checked={account.is_tracked}
                        onCheckedChange={(checked) =>
                            save({ is_tracked: checked === true })
                        }
                    />
                    <Label htmlFor={`tracked-${account.public_id}`}>
                        Követés
                    </Label>
                </div>
                {isAdminView && (
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id={`hidden-${account.public_id}`}
                            checked={account.is_hidden}
                            onCheckedChange={(checked) =>
                                save({ is_hidden: checked === true })
                            }
                        />
                        <Label htmlFor={`hidden-${account.public_id}`}>
                            Elrejtés
                        </Label>
                    </div>
                )}
            </div>
            {account.can_import_statement && (
                <Link
                    href={importStatement(account.public_id)}
                    className="inline-block text-sm underline underline-offset-4"
                >
                    Kivonat betöltése
                </Link>
            )}
        </li>
    );
}

export default function BanksIndex({
    connections,
    otherConnections,
    banks,
    banksUnavailable,
}: Props) {
    const [selected, setSelected] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit() {
        const bank = banks.find((b) => `${b.country}|${b.name}` === selected);

        if (bank) {
            link(bank.name, bank.country, setErrors);
        }
    }

    return (
        <>
            <Head title="Bankok" />

            <div className="space-y-8 p-4">
                <Heading
                    title="Bankok"
                    description="Bankkapcsolatok és a hozzájuk tartozó számlák"
                />

                <section className="space-y-3">
                    <h3 className="font-medium">Új bank bekötése</h3>
                    {banksUnavailable ? (
                        <p className="text-sm text-muted-foreground">
                            A bankok listája most nem érhető el.
                        </p>
                    ) : (
                        <div className="flex flex-wrap items-center gap-2">
                            <select
                                aria-label="Bank"
                                className="h-9 min-w-56 rounded-md border bg-transparent px-3 text-sm"
                                value={selected}
                                onChange={(event) =>
                                    setSelected(event.target.value)
                                }
                            >
                                <option value="">Válassz bankot…</option>
                                {banks.map((bank) => (
                                    <option
                                        key={`${bank.country}|${bank.name}`}
                                        value={`${bank.country}|${bank.name}`}
                                    >
                                        {bank.name}
                                    </option>
                                ))}
                            </select>
                            <Button disabled={selected === ''} onClick={submit}>
                                Bank bekötése
                            </Button>
                        </div>
                    )}
                    <InputError message={errors.aspsp_name} />
                </section>

                <section className="space-y-4">
                    {connections.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Még nincs bekötött bank.
                        </p>
                    )}
                    {connections.map((connection) => (
                        <div key={connection.public_id} className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="space-y-1">
                                    <div className="flex items-center gap-2">
                                        <h3 className="font-medium">
                                            {connection.aspsp_name}
                                        </h3>
                                        <StatusBadge
                                            status={connection.status}
                                        />
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Érvényes eddig:{' '}
                                        {formatDate(connection.valid_until)}
                                    </p>
                                </div>
                                {!banksUnavailable && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            link(
                                                connection.aspsp_name,
                                                connection.aspsp_country,
                                                setErrors,
                                            )
                                        }
                                    >
                                        Újrakötés
                                    </Button>
                                )}
                            </div>
                            <ul className="space-y-2">
                                {connection.accounts.map((account) => (
                                    <AccountItem
                                        key={account.public_id}
                                        account={account}
                                    />
                                ))}
                            </ul>
                        </div>
                    ))}
                </section>

                {otherConnections && (
                    <section className="space-y-3">
                        <h3 className="font-medium">
                            A másik felhasználó bankjai
                        </h3>
                        {otherConnections.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                Nincs bekötött bank.
                            </p>
                        )}
                        <ul className="space-y-2">
                            {otherConnections.map((connection, index) => (
                                <li
                                    key={index}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm"
                                >
                                    <span>
                                        {connection.owner_name} ·{' '}
                                        {connection.aspsp_name}
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <StatusBadge
                                            status={connection.status}
                                        />
                                        <span className="text-xs text-muted-foreground">
                                            Érvényes eddig:{' '}
                                            {formatDate(connection.valid_until)}
                                        </span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}
