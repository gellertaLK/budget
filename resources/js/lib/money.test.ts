import { describe, expect, it } from 'vitest';
import { formatHuf, formatMoney } from './money';

describe('money', () => {
    it('formats HUF without decimals', () => {
        expect(formatHuf(24130000)).toBe('241\u00a0300\u00a0Ft');
        expect(formatHuf(-89000)).toBe('-890\u00a0Ft');
    });

    it('formats other currencies with their decimals', () => {
        expect(formatMoney(-1050, 'EUR')).toMatch(/^-10,50\s€$/);
    });
});
