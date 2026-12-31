import { describe, expect, it } from 'vitest';
import { foldText, ruleMatchesSearch } from './rule-search';
import type { Rule } from './rule-text';

const rule = (pattern: string, category_name: string): Rule => ({
    id: 1,
    field: 'counterparty',
    operator: 'contains',
    pattern,
    account_name: null,
    direction: null,
    amount_min_huf_minor: null,
    amount_max_huf_minor: null,
    category_name,
    beneficiary: null,
    beneficiary_user_name: null,
    hides: false,
});

describe('foldText', () => {
    it('ignores accents, case and extra spaces', () => {
        expect(foldText('  Árvíztűrő   tükörfúrógép ')).toBe(
            'ARVIZTURO TUKORFUROGEP',
        );
    });
});

describe('ruleMatchesSearch', () => {
    it('matches the pattern or the category name, accent- and case-insensitively', () => {
        expect(ruleMatchesSearch(rule('LIDL', 'Élelmiszer'), 'lid')).toBe(true);
        expect(ruleMatchesSearch(rule('LIDL', 'Élelmiszer'), 'elelmi')).toBe(
            true,
        );
        expect(ruleMatchesSearch(rule('Díjbeszedő', 'Rezsi'), 'DIJBE')).toBe(
            true,
        );
        expect(ruleMatchesSearch(rule('LIDL', 'Élelmiszer'), 'spar')).toBe(
            false,
        );
    });

    it('matches everything for an empty or blank search', () => {
        expect(ruleMatchesSearch(rule('LIDL', 'Élelmiszer'), '')).toBe(true);
        expect(ruleMatchesSearch(rule('LIDL', 'Élelmiszer'), '   ')).toBe(true);
    });
});
