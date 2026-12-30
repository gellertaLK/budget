import { Badge } from '@/components/ui/badge';
import {
    beneficiaryLabel,
    ruleConditions,
    ruleSentence,
} from '@/lib/rule-text';
import type { Rule } from '@/lib/rule-text';

type Props = {
    rule: Rule;
    prefix?: string;
};

export default function RuleSummary({ rule, prefix }: Props) {
    const beneficiary = beneficiaryLabel(rule);
    const extra = ruleConditions(rule);

    return (
        <div className="min-w-0 flex-1">
            <p className="font-medium break-words">
                {prefix}
                {ruleSentence(rule)} → {rule.category_name}
                {beneficiary && `, ${beneficiary}`}
            </p>
            {(extra.length > 0 || rule.hides) && (
                <div className="flex flex-wrap gap-1 pt-1">
                    {extra.map((text) => (
                        <Badge key={text} variant="outline">
                            {text}
                        </Badge>
                    ))}
                    {rule.hides && <Badge variant="secondary">elrejt</Badge>}
                </div>
            )}
        </div>
    );
}
