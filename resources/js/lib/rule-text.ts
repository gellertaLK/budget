import { formatHuf } from '@/lib/money';

export type Rule = {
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

export type RuleMatchStatus =
    | 'split'
    | 'transfer'
    | 'manual'
    | 'other_rule'
    | 'no_effect'
    | 'this_rule';

export const RULE_MATCH_LABEL: Record<RuleMatchStatus, string> = {
    split: 'bontott',
    transfer: 'átvezetés',
    manual: 'kézzel',
    other_rule: 'másik szabály',
    no_effect: 'nem hat',
    this_rule: 'ez a szabály',
};

export const RULE_MATCH_ORDER: RuleMatchStatus[] = [
    'this_rule',
    'other_rule',
    'manual',
    'transfer',
    'split',
    'no_effect',
];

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

export function beneficiaryLabel(rule: Rule): string | null {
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

export function ruleSentence(rule: Rule): string {
    return rule.operator === 'empty'
        ? `Ha ${EMPTY_FIELD_LABEL[rule.field]} üres`
        : `Ha ${FIELD_LABEL[rule.field]} ${OPERATOR_LABEL[rule.operator]}: „${rule.pattern}”`;
}

export function ruleConditions(rule: Rule): string[] {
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

export function ruleBreakdown(
    counts: Partial<Record<RuleMatchStatus, number>>,
): string {
    return RULE_MATCH_ORDER.filter((status) => (counts[status] ?? 0) > 0)
        .map((status) => `${counts[status]} ${RULE_MATCH_LABEL[status]}`)
        .join(' · ');
}
