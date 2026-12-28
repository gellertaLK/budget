import { describe, expect, it } from 'vitest';
import { shouldReloadAfterFailedVisit } from './access-recovery';

describe('shouldReloadAfterFailedVisit', () => {
    it('reloads when online and never reloaded', () => {
        expect(
            shouldReloadAfterFailedVisit({
                online: true,
                lastReloadAt: null,
                now: 1000,
            }),
        ).toBe(true);
    });

    it('does not reload when offline', () => {
        expect(
            shouldReloadAfterFailedVisit({
                online: false,
                lastReloadAt: null,
                now: 1000,
            }),
        ).toBe(false);
    });

    it('does not reload again within 60 seconds', () => {
        expect(
            shouldReloadAfterFailedVisit({
                online: true,
                lastReloadAt: 1000,
                now: 30_000,
            }),
        ).toBe(false);
    });

    it('reloads again after 60 seconds', () => {
        expect(
            shouldReloadAfterFailedVisit({
                online: true,
                lastReloadAt: 1000,
                now: 62_000,
            }),
        ).toBe(true);
    });
});
