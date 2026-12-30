import { describe, expect, it } from 'vitest';
import { toastDuration } from './toast-duration';

describe('toastDuration', () => {
    it('keeps non-error toasts short', () => {
        expect(toastDuration('success')).toBe(1500);
        expect(toastDuration('info')).toBe(1500);
        expect(toastDuration('warning')).toBe(1500);
    });

    it('keeps error toasts readable', () => {
        expect(toastDuration('error')).toBe(5000);
    });
});
