import { expect, test } from 'vitest';
import { formatDate } from './format-date';

test('formats a date the Hungarian way in Budapest time', () => {
    expect(formatDate('2027-06-20T10:00:00+00:00')).toBe('2027. 06. 20.');
});

test('uses the Budapest calendar day around midnight', () => {
    expect(formatDate('2027-06-20T22:30:00+00:00')).toBe('2027. 06. 21.');
});

test('missing date shows a dash', () => {
    expect(formatDate(null)).toBe('-');
});
