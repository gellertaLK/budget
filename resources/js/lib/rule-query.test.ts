import { describe, expect, it } from 'vitest';
import { buildListQuery, withoutPage } from './rule-query';

const base = {
    month: '2026-12',
    account: '',
    category: '',
    beneficiary: '',
    hidden: false,
    rule: '',
    type: '',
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

describe('buildListQuery type', () => {
    it('keeps the overview return address', () => {
        expect(
            buildListQuery({ ...base, back: '/?month=2026-12&focus=3' }, false),
        ).toEqual({ month: base.month, back: '/?month=2026-12&focus=3' });
        expect(buildListQuery({ ...base, back: '' }, false)).toEqual({
            month: base.month,
        });
    });

    it('keeps a type and drops an empty one', () => {
        expect(buildListQuery({ ...base, type: 'income' }, false)).toEqual({
            month: '2026-12',
            type: 'income',
        });
        expect(buildListQuery(base, false)).not.toHaveProperty('type');
    });
});

describe('withoutPage', () => {
    it('drops the page parameter and keeps the rest', () => {
        expect(withoutPage('/transactions?month=all&rule=3&page=2')).toBe(
            '/transactions?month=all&rule=3',
        );
    });

    it('leaves a url without a page unchanged', () => {
        expect(withoutPage('/transactions?month=all&rule=3')).toBe(
            '/transactions?month=all&rule=3',
        );
    });

    it('returns the bare path when page was the only parameter', () => {
        expect(withoutPage('/transactions?page=4')).toBe('/transactions');
    });
});
