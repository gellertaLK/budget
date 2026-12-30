import { describe, expect, it } from 'vitest';
import { filesSignature } from './statement-files';

const file = (name: string, size: number, lastModified = 1) => ({
    name,
    size,
    lastModified,
});

describe('filesSignature', () => {
    it('is the same for the same files in the same order', () => {
        expect(filesSignature([file('a.pdf', 10), file('b.pdf', 20)])).toBe(
            filesSignature([file('a.pdf', 10), file('b.pdf', 20)]),
        );
    });

    it('differs when a file is swapped for another with the same count', () => {
        expect(filesSignature([file('a.pdf', 10)])).not.toBe(
            filesSignature([file('b.pdf', 10)]),
        );
        expect(filesSignature([file('a.pdf', 10)])).not.toBe(
            filesSignature([file('a.pdf', 11)]),
        );
        expect(filesSignature([file('a.pdf', 10, 1)])).not.toBe(
            filesSignature([file('a.pdf', 10, 2)]),
        );
    });

    it('differs when the order changes', () => {
        expect(filesSignature([file('a.pdf', 1), file('b.pdf', 2)])).not.toBe(
            filesSignature([file('b.pdf', 2), file('a.pdf', 1)]),
        );
    });
});
