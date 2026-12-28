import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { describe, expect, it } from 'vitest';

// public/sw.js is plain JS without a bundler, so the real function is extracted from the file
// and evaluated here: the test covers the shipped code, not a copy.
function loadSafeUrl(): (value: unknown) => string {
    const source = readFileSync('public/sw.js', 'utf8');
    const match = source.match(/function safeUrl\(value\) \{[\s\S]*?\n\}\n/);

    if (!match) {
        throw new Error('safeUrl not found in sw.js');
    }

    return runInNewContext(`${match[0]}; safeUrl`, {
        self: { location: { origin } },
        URL,
    });
}

const origin = 'https://budget.example';

describe('service worker safeUrl', () => {
    const safeUrl = loadSafeUrl();

    it('keeps same-origin paths, queries and hashes', () => {
        expect(safeUrl('/banks')).toBe(`${origin}/banks`);
        expect(safeUrl('/banks?a=1#x')).toBe(`${origin}/banks?a=1#x`);
    });

    it.each(['/.//evil', '/a/..//evil'])(
        'keeps %j on the same origin',
        (value) => {
            expect(safeUrl(value).startsWith(`${origin}/`)).toBe(true);
        },
    );

    it.each([
        '//evil',
        '/\\evil',
        '/\t/evil',
        '/\n/evil',
        'https://evil',
        'javascript:alert(1)',
    ])('rejects %j', (value) => {
        expect(safeUrl(value)).toBe('/');
    });

    it('rejects non-strings', () => {
        expect(safeUrl(42)).toBe('/');
        expect(safeUrl(undefined)).toBe('/');
    });
});
