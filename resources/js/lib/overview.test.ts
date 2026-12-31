import { describe, expect, it } from 'vitest';
import { delta, donutSlices } from './overview';

const cat = (name: string, spent: number) => ({ name, spent });

describe('donutSlices', () => {
    it('keeps positive spending only, largest first', () => {
        expect(
            donutSlices([
                cat('A', 100),
                cat('B', -50),
                cat('C', 0),
                cat('D', 300),
            ]),
        ).toEqual([
            { name: 'D', value: 300 },
            { name: 'A', value: 100 },
        ]);
    });

    it('sums everything past the sixth slice into Többi', () => {
        const slices = donutSlices(
            [1, 2, 3, 4, 5, 6, 7, 8].map((n) => cat(`K${n}`, n * 10)),
        );

        expect(slices).toHaveLength(7);
        expect(slices[0]).toEqual({ name: 'K8', value: 80 });
        expect(slices[6]).toEqual({ name: 'Többi', value: 30 });
    });

    it('omits Többi when exactly six slices remain', () => {
        const slices = donutSlices(
            [1, 2, 3, 4, 5, 6].map((n) => cat(`K${n}`, n)),
        );

        expect(slices.map((s) => s.name)).not.toContain('Többi');
    });
});

describe('delta', () => {
    it('is na without a baseline', () => {
        expect(delta(100, null)).toEqual({
            kind: 'na',
            amount: 0,
            percent: null,
        });
    });

    it('reports up, down and same with percent', () => {
        expect(delta(150, 100)).toEqual({
            kind: 'up',
            amount: 50,
            percent: 50,
        });
        expect(delta(80, 100)).toEqual({
            kind: 'down',
            amount: -20,
            percent: -20,
        });
        expect(delta(100, 100)).toEqual({
            kind: 'same',
            amount: 0,
            percent: 0,
        });
    });

    it('has no percent against a zero baseline', () => {
        expect(delta(500, 0)).toEqual({
            kind: 'up',
            amount: 500,
            percent: null,
        });
    });
});
