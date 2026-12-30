# Rule matches ("eye") – close-out

Branch `rule-matches`: three tasks, run subagent-driven, with a review after each task, a whole-branch review and one fix wave.

## Verification (final head)

| Check                                        | Result     |
| -------------------------------------------- | ---------- |
| `php artisan test`                           | 359 passed |
| `composer types:check`                       | OK         |
| `wayfinder:generate` + `npm run types:check` | OK         |
| `npm run check`                              | OK         |
| `npm run test:js`                            | 67 passed  |
| `composer lint`                              | OK         |

Browser check on dev at 390 px, with invented rules, later removed:

- the eye opens the filtered list;
- the banner shows the full rule text, the condition badges and the breakdown;
- the badges show;
- `másik szabály` jumps to the winning rule;
- edit → Mentés returns to the list;
- `Szűrő törlése` drops only the rule;
- no console errors.

## Rulings

1. **Breakdown order.** The order is `this_rule, other_rule, manual, transfer, split, no_effect`. The plan's "table order, reversed" wording was imprecise; this order agrees with the spec example.
2. **Order of `counts` keys.** Tests ignore key order. The client sets the order.
3. **Browser check.** Done by the controller, not the implementer.
4. **Banner text and tap target.** The final review rated two findings Minor; they were re-graded Important by their effect and fixed:
    - the banner now shows the beneficiary, the condition badges and `elrejt`, as on the Szabályok page (shared `RuleSummary`);
    - the `másik szabály` link is at least 44 px tall on mobile.
5. **Edit return.** The `back` link now drops `page`, so an edit cannot return to a page past the end.
6. **Member props kept.** The member still receives `filters.rule: ''` and `rule_filter: null`. This reveals no rule, count or item, the same way `filters.hidden: false` does today.

## Deferred minors

- `RuleMatches` uses `takeUntil`, which assumes the viewed rule is in the loaded set. That always holds for a saved rule.
- There is no regression test for a `back` value with `//` after `?`, or with percent-encoding. The code is safe.
- `whereIn` over every matched id grows with the data. Today that is about 2300 at most, well under the Postgres limit.
- `rule=007` is normalised to `7`.
- The banner's breakdown check ignores zero values. The server never sends zero counts.
- `withoutPage` re-encodes the query through `URLSearchParams`. This is harmless.
- The import order in `transactions/index.tsx` is slightly off (cosmetic).
- The matches are recomputed on every request, roughly 0.1–1 s for a broad, late rule. This is acceptable for an admin tool; cache them if it gets slow.
