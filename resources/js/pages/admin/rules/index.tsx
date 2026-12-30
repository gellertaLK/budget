import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Eye, Pencil } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    beneficiaryLabel,
    ruleConditions,
    ruleSentence,
} from '@/lib/rule-text';
import type { Rule } from '@/lib/rule-text';
import { create, edit, move } from '@/routes/admin/rules';
import { index as transactionsIndex } from '@/routes/transactions';

type Props = {
    rules: Rule[];
};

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
                        const extra = ruleConditions(rule);

                        return (
                            <li
                                key={rule.id}
                                className="flex items-center gap-2 rounded-lg border p-2"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium break-words">
                                        {ruleSentence(rule)} →{' '}
                                        {rule.category_name}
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
                                    aria-label="Találatok"
                                    asChild
                                >
                                    <Link
                                        href={transactionsIndex({
                                            query: {
                                                rule: rule.id,
                                                month: 'all',
                                            },
                                        })}
                                    >
                                        <Eye />
                                    </Link>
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
