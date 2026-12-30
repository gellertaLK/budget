import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Pencil } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatHuf } from '@/lib/money';
import { create, edit, move } from '@/routes/admin/rules';

type Rule = {
    id: number;
    field: 'counterparty' | 'description' | 'any';
    operator: 'contains' | 'equals' | 'empty';
    pattern: string;
    account_name: string | null;
    direction: 'debit' | 'credit' | null;
    amount_min_huf_minor: number | null;
    amount_max_huf_minor: number | null;
    category_name: string;
    beneficiary: 'shared' | 'payer' | 'user' | null;
    beneficiary_user_name: string | null;
    hides: boolean;
};

type Props = {
    rules: Rule[];
};

const FIELD_LABEL: Record<Rule['field'], string> = {
    counterparty: 'a partner',
    description: 'a közlemény',
    any: 'bármelyik szöveg',
};

const OPERATOR_LABEL: Record<Rule['operator'], string> = {
    contains: 'tartalmazza',
    equals: 'pontosan',
    empty: 'üres',
};

const EMPTY_FIELD_LABEL: Record<Rule['field'], string> = {
    counterparty: 'a partner',
    description: 'a közlemény',
    any: 'a partner és a közlemény is',
};

const DIRECTION_LABEL = { debit: 'kiadás', credit: 'bevétel' } as const;

function beneficiaryLabel(rule: Rule): string | null {
    switch (rule.beneficiary) {
        case 'shared':
            return 'közös';
        case 'payer':
            return 'aki fizette';
        case 'user':
            return rule.beneficiary_user_name;
        default:
            return null;
    }
}

function conditions(rule: Rule): string[] {
    const parts: string[] = [];

    if (rule.account_name) {
        parts.push(`számla: ${rule.account_name}`);
    }
    if (rule.direction) {
        parts.push(DIRECTION_LABEL[rule.direction]);
    }
    if (rule.amount_min_huf_minor !== null) {
        parts.push(`min. ${formatHuf(rule.amount_min_huf_minor)}`);
    }
    if (rule.amount_max_huf_minor !== null) {
        parts.push(`max. ${formatHuf(rule.amount_max_huf_minor)}`);
    }

    return parts;
}

export default function RulesIndex({ rules }: Props) {
    function reorder(id: number, direction: 'up' | 'down') {
        router.patch(move(id).url, { direction }, { preserveScroll: true });
    }

    return (
        <>
            <Head title="Szabályok" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Szabályok"
                        description="Fentről lefelé az első egyező szabály dönt"
                    />
                    <Button asChild>
                        <Link href={create()}>Új szabály</Link>
                    </Button>
                </div>

                {rules.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Még nincs szabály.
                    </p>
                )}

                <ul className="max-w-2xl space-y-2">
                    {rules.map((rule, index) => {
                        const beneficiary = beneficiaryLabel(rule);
                        const extra = conditions(rule);

                        return (
                            <li
                                key={rule.id}
                                className="flex items-center gap-2 rounded-lg border p-2"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium break-words">
                                        {rule.operator === 'empty'
                                            ? `Ha ${EMPTY_FIELD_LABEL[rule.field]} üres`
                                            : `Ha ${FIELD_LABEL[rule.field]} ${OPERATOR_LABEL[rule.operator]}: „${rule.pattern}”`}{' '}
                                        → {rule.category_name}
                                        {beneficiary && `, ${beneficiary}`}
                                    </p>
                                    {(extra.length > 0 || rule.hides) && (
                                        <div className="flex flex-wrap gap-1 pt-1">
                                            {extra.map((text) => (
                                                <Badge
                                                    key={text}
                                                    variant="outline"
                                                >
                                                    {text}
                                                </Badge>
                                            ))}
                                            {rule.hides && (
                                                <Badge variant="secondary">
                                                    elrejt
                                                </Badge>
                                            )}
                                        </div>
                                    )}
                                </div>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    aria-label="Feljebb"
                                    disabled={index === 0}
                                    onClick={() => reorder(rule.id, 'up')}
                                >
                                    <ArrowUp />
                                </Button>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    aria-label="Lejjebb"
                                    disabled={index === rules.length - 1}
                                    onClick={() => reorder(rule.id, 'down')}
                                >
                                    <ArrowDown />
                                </Button>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    aria-label="Szerkesztés"
                                    asChild
                                >
                                    <Link href={edit(rule.id)}>
                                        <Pencil />
                                    </Link>
                                </Button>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </>
    );
}
