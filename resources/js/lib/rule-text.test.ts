import { describe, expect, it } from 'vitest';
import { ruleBreakdown, ruleConditions, ruleSentence } from './rule-text';
import type { Rule } from './rule-text';

const rule = (overrides: Partial<Rule> = {}): Rule => ({
    id: 1,
    field: 'counterparty',
    operator: 'contains',
    pattern: 'LIDL',
    account_name: null,
    direction: null,
    amount_min_huf_minor: null,
    amount_max_huf_minor: null,
    category_name: 'Élelmiszer',
    beneficiary: null,
    beneficiary_user_name: null,
    hides: false,
    ...overrides,
});

describe('ruleSentence', () => {
    it('describes a contains rule', () => {
        expect(ruleSentence(rule())).toBe('Ha a partner tartalmazza: „LIDL”');
    });

    it('describes an equals rule on the description', () => {
        expect(
            ruleSentence(
                rule({
                    field: 'description',
                    operator: 'equals',
                    pattern: 'x',
                }),
            ),
        ).toBe('Ha a közlemény pontosan: „x”');
    });

    it('describes the any field', () => {
        expect(ruleSentence(rule({ field: 'any' }))).toBe(
            'Ha bármelyik szöveg tartalmazza: „LIDL”',
        );
    });

    it('describes empty rules for each field', () => {
        expect(ruleSentence(rule({ operator: 'empty' }))).toBe(
            'Ha a partner üres',
        );
        expect(
            ruleSentence(rule({ operator: 'empty', field: 'description' })),
        ).toBe('Ha a közlemény üres');
        expect(ruleSentence(rule({ operator: 'empty', field: 'any' }))).toBe(
            'Ha a partner és a közlemény is üres',
        );
    });
});

describe('ruleConditions', () => {
    it('is empty without extra conditions', () => {
        expect(ruleConditions(rule())).toEqual([]);
    });

    it('lists account and direction', () => {
        expect(
            ruleConditions(rule({ account_name: 'CIB', direction: 'debit' })),
        ).toEqual(['számla: CIB', 'kiadás']);
    });
});

describe('ruleBreakdown', () => {
    it('lists non-zero statuses in order', () => {
        expect(ruleBreakdown({ this_rule: 20, other_rule: 2, manual: 1 })).toBe(
            '20 ez a szabály · 2 másik szabály · 1 kézzel',
        );
    });

    it('is empty without counts', () => {
        expect(ruleBreakdown({})).toBe('');
    });
});
