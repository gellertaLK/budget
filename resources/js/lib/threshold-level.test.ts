import { describe, expect, it } from 'vitest';
import { thresholdLevel } from './threshold-level';

describe('thresholdLevel', () => {
    it('is ok below the warning percent', () => {
        expect(thresholdLevel(79, 100, 80)).toBe('ok');
    });

    it('warns from the warning percent up to the amount itself', () => {
        expect(thresholdLevel(80, 100, 80)).toBe('warning');
        expect(thresholdLevel(100, 100, 80)).toBe('warning');
    });

    it('is exceeded only above the amount', () => {
        expect(thresholdLevel(101, 100, 80)).toBe('exceeded');
    });

    it('never warns when the warning is off', () => {
        expect(thresholdLevel(99, 100, null)).toBe('ok');
        expect(thresholdLevel(101, 100, null)).toBe('exceeded');
    });
});
