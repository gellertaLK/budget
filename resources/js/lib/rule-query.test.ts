import { describe, expect, it } from 'vitest';
import { buildListQuery } from './rule-query';

const base = {
    month: '2026-12',
    account: '',
    category: '',
    beneficiary: '',
    hidden: false,
    rule: '',
};

describe('buildListQuery', () => {
    it('always has the month', () => {
        expect(buildListQuery(base, true)).toEqual({ month: '2026-12' });
    });

    it('keeps the rule when other values change', () => {
        expect(
            buildListQuery({ ...base, rule: '5', category: '3' }, true),
        ).toEqual({ month: '2026-12', category: '3', rule: '5' });
    });

    it('drops an empty rule', () => {
        expect(buildListQuery({ ...base, rule: '' }, true)).not.toHaveProperty(
            'rule',
        );
    });

    it('sends hidden only for the admin', () => {
        expect(buildListQuery({ ...base, hidden: true }, true)).toEqual({
            month: '2026-12',
            hidden: '1',
        });
        expect(buildListQuery({ ...base, hidden: true }, false)).toEqual({
            month: '2026-12',
        });
    });

    it('keeps account and beneficiary', () => {
        expect(
            buildListQuery(
                { ...base, account: 'a', beneficiary: 'shared' },
                false,
            ),
        ).toEqual({ month: '2026-12', account: 'a', beneficiary: 'shared' });
    });
});
