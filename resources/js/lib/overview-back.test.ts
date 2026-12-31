import { describe, expect, it } from 'vitest';
import {
    focusedCategory,
    overviewBackUrl,
    safeOverviewBack,
} from './overview-back';

describe('overviewBackUrl', () => {
    it('keeps the month, the comparison and the tapped category', () => {
        expect(overviewBackUrl('2026-12', 'avg', 12)).toBe(
            '/?month=2026-12&compare=avg&focus=12',
        );
    });

    it('names the uncategorized row', () => {
        expect(overviewBackUrl('2026-11', 'prev', 0)).toBe(
            '/?month=2026-11&compare=prev&focus=none',
        );
    });
});

describe('safeOverviewBack', () => {
    it('accepts overview urls only', () => {
        expect(safeOverviewBack('/?month=2026-12&compare=avg&focus=12')).toBe(
            '/?month=2026-12&compare=avg&focus=12',
        );
        expect(safeOverviewBack('/')).toBe('/');
        expect(safeOverviewBack('/?month=2026-12&focus=none')).toBe(
            '/?month=2026-12&focus=none',
        );
    });

    it('rejects anything else', () => {
        for (const value of [
            null,
            undefined,
            '',
            '//evil.example/',
            'https://evil.example/',
            '/transactions',
            '/\\evil',
            '/?month=2026-12#cat-12',
            '/?a=1#<script>',
            'javascript:alert(1)',
        ]) {
            expect(safeOverviewBack(value)).toBeNull();
        }
    });
});

describe('focusedCategory', () => {
    it('reads the focus parameter', () => {
        expect(focusedCategory('?month=2026-12&focus=12')).toBe(12);
        expect(focusedCategory('?focus=none')).toBe(0);
    });

    it('ignores a missing or malformed value', () => {
        expect(focusedCategory('?month=2026-12')).toBeNull();
        expect(focusedCategory('?focus=12x')).toBeNull();
        expect(focusedCategory('?focus=')).toBeNull();
    });
});
