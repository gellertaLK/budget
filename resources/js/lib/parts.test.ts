import { describe, expect, it } from 'vitest';
import {
    beneficiaryName,
    formatForintInput,
    parseForint,
    remainder,
} from './parts';

describe('parseForint', () => {
    it('reads spaces, a decimal comma and a decimal point', () => {
        expect(parseForint('1 234,5')).toBe(123450);
        expect(parseForint('1\u00a0234')).toBe(123400);
        expect(parseForint('0,07')).toBe(7);
        expect(parseForint('12.30')).toBe(1230);
        expect(parseForint('500')).toBe(50000);
    });

    it('reads a minus sign', () => {
        expect(parseForint('-1 000')).toBe(-100000);
        expect(parseForint('-0,5')).toBe(-50);
    });

    it('rejects junk', () => {
        expect(parseForint('')).toBeNull();
        expect(parseForint('   ')).toBeNull();
        expect(parseForint('abc')).toBeNull();
        expect(parseForint('12abc')).toBeNull();
        expect(parseForint('1,234')).toBeNull();
        expect(parseForint('1,2,3')).toBeNull();
        expect(parseForint('--5')).toBeNull();
        expect(parseForint('5-')).toBeNull();
        expect(parseForint('-')).toBeNull();
        expect(parseForint(',5')).toBeNull();
    });

    it('rejects amounts beyond the safe range', () => {
        expect(parseForint('99999999999999999999')).toBeNull();
    });
});

describe('formatForintInput', () => {
    it('writes minor units the way parseForint reads them', () => {
        expect(formatForintInput(123450)).toBe('1234,5');
        expect(formatForintInput(123400)).toBe('1234');
        expect(formatForintInput(7)).toBe('0,07');
        expect(formatForintInput(-50)).toBe('-0,5');
        expect(formatForintInput(0)).toBe('0');
    });

    it('round-trips', () => {
        for (const minor of [0, 1, 99, 100, 123456, -123456, -5]) {
            expect(parseForint(formatForintInput(minor))).toBe(minor);
        }
    });
});

describe('remainder', () => {
    it('is the total minus the other parts', () => {
        expect(remainder(10000, [3000, 2000])).toBe(5000);
        expect(remainder(10000, [])).toBe(10000);
    });

    it('works with negative amounts', () => {
        expect(remainder(-10000, [-3000, -2000])).toBe(-5000);
        expect(remainder(-10000, [2000])).toBe(-12000);
        expect(remainder(5000, [-1000])).toBe(6000);
    });
});

describe('beneficiaryName', () => {
    const users = [
        { id: 1, name: 'Anna', is_active: true },
        { id: 2, name: 'Béla', is_active: false },
    ];

    it('is null for közös', () => {
        expect(beneficiaryName(null, users)).toBeNull();
    });

    it('resolves active and inactive users by name', () => {
        expect(beneficiaryName(1, users)).toBe('Anna');
        expect(beneficiaryName(2, users)).toBe('Béla');
    });

    it('falls back only for an id that is not in the list', () => {
        expect(beneficiaryName(9, users)).toBe('ismeretlen');
    });
});
