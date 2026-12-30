# CIB statement import — close-out

Executed 2026-12-30 with subagent-driven development on branch `cib-import` (165011c..e4da857), merged fast-forward into master and deployed with the owner's OK (production = e4da857, poppler-utils 22.12.0 in the app image).

## Verification

- Five checks green on e4da857: 333 PHP tests, PHPStan, tsc, formatting/lint, 51 JS tests.
- Real statements (count-only runs by the controller; no statement text read): 5 files parse, every balance chain closes, 32/22/22/25/23 items (124), 124 unique import keys, 0 items outside the statement period, mapper output without information sentences or `;`, cards masked, every transfer with account line and name.
- Statement periods: 2026-05-30–06-30, July, August, September, 2026-10-31–11-30 (October not among the files; not needed, the bank API covers from 2026-09-30).
- Browser check on dev at 390 px with an invented CIB account: preview, import, toast, re-upload shows „már betöltve” with Betöltés disabled.
- Production after deploy: statement routes and `budget:statement-check` present, no errors in the logs.

## Rulings

1. MiniPdf uses Helvetica 6 pt instead of 8 pt so fixture words never merge in pdftotext — cost if wrong: test-helper geometry only.
2. The sync-lock test probes the lock from inside the sync through a faked HTTP response, because `BankSync` is final — cost if wrong: none.
3. Overlap pairing: exact same-day, same-amount pairs first, then the 5-day window against still unpaired rows within ±3 days; the already-loaded check precedes the window check — cost if wrong: preview counts shift by a few.
4. A `Közlemény:` that wraps onto further lines is joined into the notice until a `Bank által` or `Végpontok közti azonosító` line — cost if wrong: slightly different text on wrapped notices.
5. The plan's expected item counts (34/24/23/26/24) were a miscount; the real 32/22/22/25/23 match the masked date pairs and every chain closes — cost if wrong: none found.
6. One final fix wave: detection and categorizing always run after an import, the new-items push counts only bank rows, Betöltés is tied to the previewed files, uploads are capped at 20 MB total — cost if wrong: a slightly larger diff.

## Deferred minors

- Tests: no garbled-XML or missing-binary case for `PdfText`; the timeout test is timing-based; the next-line-is-a-date guard and the already-loaded-before-window order are not pinned; the fee test cannot fail on `0,97`; the generic-error upload test hooks a DB query; no tests for the 12-file cap, the 10 MB limit or a preview `StatementException`.
- Parser: stray lines at x ≥ 75 in the item region would join the description (none in the real files); the footer check compares `CIB` without folding; an empty value-date line shifts `lines[0]`.
- Mapper: the `BANK ALTAL` guard in the notice continuation is dead code; a nameless transfer would take the notice as its name (none in the real files).
- Import: two same-day, same-amount items without a reference would collapse into one key (all 124 real items have a reference); `sameKey`/`sameText` count empty-vs-empty as a match; the sync lock lives 300 s (the push no longer depends on it).
- UI: „Épp banki lekérés fut” also appears when a second import holds the lock; the GET preview redirect does not check CIB itself (the create page 404s); the 20 MB total is checked only on the server.
