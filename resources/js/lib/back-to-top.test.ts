import { describe, expect, it } from 'vitest';
import { showsBackToTop } from './back-to-top';

describe('showsBackToTop', () => {
    it('stays hidden within the first screen', () => {
        expect(showsBackToTop(0, 800)).toBe(false);
        expect(showsBackToTop(800, 800)).toBe(false);
    });

    it('shows once the page is scrolled past one screen', () => {
        expect(showsBackToTop(801, 800)).toBe(true);
    });
});
