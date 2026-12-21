import { expect, test } from 'vitest';
import { pageTitle } from './page-title';

test('page title gets the app name suffix', () => {
    expect(pageTitle('Játék', 'Budget')).toBe('Játék - Budget');
});

test('no title or the app name itself is not doubled', () => {
    expect(pageTitle('', 'Budget')).toBe('Budget');
    expect(pageTitle('Budget', 'Budget')).toBe('Budget');
});
