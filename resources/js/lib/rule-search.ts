import type { Rule } from '@/lib/rule-text';

/** Accent-, case- and whitespace-insensitive form of a text, like the server's rule matching (TextFold). */
export function foldText(text: string): string {
    return text
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toUpperCase()
        .replace(/\s+/g, ' ')
        .trim();
}

/** Whether the rule's text or category name contains the search; a blank search matches every rule. */
export function ruleMatchesSearch(rule: Rule, search: string): boolean {
    const needle = foldText(search);

    if (needle === '') {
        return true;
    }

    return (
        foldText(rule.pattern).includes(needle) ||
        foldText(rule.category_name).includes(needle)
    );
}
