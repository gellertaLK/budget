# Plan 3a – close-out

Branch `overview-thresholds` (2cd8d03..2a929c3), built with subagent-driven development: 5 tasks, a task review after each (all clean on the first pass), a final whole-branch review (opus: ready to merge, 0 Critical/Important, 5 Minor) and one controller fix.

## Verification

| Check                                    | Result                                                                                                          |
| ---------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| php artisan test                         | 419 passed                                                                                                      |
| composer types:check                     | OK                                                                                                              |
| wayfinder:generate + npm run types:check | OK                                                                                                              |
| npm run check                            | pass                                                                                                            |
| npm run test:js                          | 78 passed                                                                                                       |
| composer lint                            | PASS                                                                                                            |
| Browser (dev, 390 px, invented data)     | Áttekintés (donut, deltas, threshold bar), Küszöbeim, Tételek `type=income` with income total; 0 console errors |

## Rulings

1. The type filter also narrows the spending total (`type=income` → Kiadás 0), consistent with "totals follow the filters". Cost if wrong: an easy tweak.
2. A moved threshold that does not collide keeps its sent-notification rows, so it does not push twice in a month.
3. Deleting a category that needs no replacement cascade-deletes its thresholds (spec silent).
4. Deleting a threshold does not run the checker (it cannot cross a limit).
5. Final review Minor 1 (Küszöbeim used the UTC month for the first 1–2 hours of a Budapest month) re-graded to user-visible and fixed: `test_page_uses_the_budapest_month_just_after_midnight` RED→GREEN, suite 419/419.

## Deferred minors

- Áttekintés with „12 havi átlag” asks for account coverage up to 13 times per request (small queries).
- A threshold that already pushed this month stays silent after being moved to another category or lowered, until next month.
- The sent row is written before the push; a failed delivery is logged, not retried.
- Pushes are sent synchronously inside save requests (no queue worker in production).
- In one checker run, an error for one user skips the remaining users of that run (the next trigger or the hourly run catches up).
- Task-level minors (unqualified column fixed in Task 2; Coverage time-zone code could be simpler; no reset button on the Tételek filters, none needed).

## Deploy notes

- New migration `2026_12_31_000002_create_spending_thresholds_table` (new tables + one nullable column with default): runs with the deploy.
- New scheduled command `budget:check-thresholds` (hourly) in the existing scheduler container.
- New npm package `recharts`.
