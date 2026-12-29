# Budget – Plan 2: Categorization – close-out

Plan: `docs/superpowers/plans/2026-12-28-penz-categorization.md`. Executed subagent-driven on branch `plan-2` (2026-12-28): one implementer and one task review per task, a final whole-branch review (opus) and one fix wave with a scoped re-review. After the owner's decisions of 2026-12-29, Tasks 9 and 10 ran with a task review each (Task 10 on opus).

## Owner decisions (2026-12-29)

- Learning: the admin's visible items learn only from visible items (Task 9).
- Account and bank connection ids: random public ids in member props and routes (Task 10).
- The note stays shared, also on a partly hidden admin item.
- Her own transfer leg stays labelled „Átvezetés” when its peer is a hidden admin leg (plan 1 M4; not critical).

## Rulings made during execution

- Ruling: work in the main checkout on branch plan-2, no separate git worktree — the dev Docker containers mount F:\myProjects\Penz, same as plan 1; master is untouched until [deploy] — cost if wrong: none, the branch isolates the work.
- Ruling R1: CategoryTree::options() nodes (parents and children) also carry `default_beneficiary` ('shared' | 'payer' | null) — T6 needs it to prefill the beneficiary — cost if wrong: one extra field in a prop.
- Ruling R2: T6 row props add `account_owner_id` (a user id, allowed in member props) so the editor can resolve „aki fizette” — cost if wrong: one extra field.
- Ruling R3: T5 `from` is looked up with Transaction::visibleTo(admin)->where('public_id', …) only when it is a valid uuid; a malformed or unknown value gives the empty create form, never a 500 — cost if wrong: an ignored bad link.
- Ruling R4: T5 prefill maps the first part's beneficiary: null → `shared`; the account owner → `payer`; another user → `user` + beneficiary_user_id; income/transfer category → null — cost if wrong: prefilled rules carry an explicit beneficiary instead of the category default; the admin can change it.
- Ruling R5: a part saved without category is stored uncategorized, and the post-save Categorizer::run(key) may auto-categorize it again if it is single-part — the spec says uncategorized items get automation; choosing a category makes it manual — cost if wrong: a user who clears a category sees it refilled.
- Ruling R6: the T1 delete toast's {n} is the number of parts moved (the UPDATE's row count), matching parts_count in the confirm — cost if wrong: a transaction with two parts in the same category counts twice.
- Ruling R7: the Task 3 test name stands; Review Focus #2 refers to it — cost if wrong: none.
- Task 1: Ruling: the form's parent select (not in the brief's UI text) is accepted — the brief's API takes parent_id and the admin needs a way to create subcategories in the UI — cost if wrong: one select to remove.
- Task 3: Ruling: an automatic part that loses its match also gets beneficiary_user_id null (közös), besides category_id and categorized_by — automation set it, automation clears it; otherwise a „kire ment” filter shows an uncategorized item as someone's — cost if wrong: a beneficiary the admin wanted kept is lost on an item that is uncategorized anyway. Implementer resumed for the fix before review.
- Task 3: Ruling: learning tie-break "highest id" uses the part id — the brief speaks of the newest manual part — cost if wrong: none in practice (same-day ties on one partner).
- Task 4: Ruling: the mismatch error formats the visible total as whole forints with a plain-space thousands separator and the sign, e.g. „A részek összege -7 000 Ft kell legyen.” — no PHP money formatter exists, and the plan's test checks for „7 000” — cost if wrong: one formatting helper to change.
- Task 4: Ruling (re-grade): reviewer Minor 3 "a 0 Ft transaction can never be saved" → Important — production has 3 zero-amount transactions (count query), they would sit in „Besorolatlan” forever and the badge could never reach 0. Fix: when the required total is 0, exactly one part with amount 0 is allowed — cost if wrong: zero items cannot be split (nothing to split).
- Task 4: Ruling (re-grade): reviewer Minor 4 "no attributes(), raw keys like „parts.0.category id” in Hungarian messages" → Important — breaks the global constraint "All UI text is Hungarian", and a category deleted while the editor is open would show it — cost if wrong: a few attribute lines.
- Task 5: Ruling: the up/down move logic is shared between categories and rules through one small helper (CategoryController's move refactored onto it) — avoids a verbatim-duplicated logic block the review rubric flags — cost if wrong: a small refactor of Task 1 code.
- Task 5: Ruling: the rule form's account select lists Account::visibleTo(admin) (all accounts) by name — the admin sees every account; "visible accounts" in the brief means those — cost if wrong: an extra account in a select.
- Task 6: Ruling: income/transfer categories disable the beneficiary select and send null; a part whose beneficiary is an inactive user keeps showing that name — cost if wrong: small UI tweak.
- Task 6: Ruling: accepted concerns — row prop category_name replaced by parts[].category_name; native <select> like the rest of the page; split amounts are typed in the transaction's direction (a minus flips it); a 44 px „Mégse” button beside the kit's close X; inactive beneficiary kept by name (save then fails validation under the part) — cost if wrong: UI tweaks.
- Task 6: Ruling: users page prop carries every user {id, name, is_active}; selects offer active users plus the part's current inactive one; part props stay five keys — cost if wrong: an inactive user's name in a prop (not secret).
- Task 7: Ruling: category/none/beneficiary filters are part-level — a row is listed when at least one of its visible parts matches, the row still shows all its visible parts, and totals sum only the matching visible parts (so a category filter's total is that category's spending) — the spec's "mire mennyi" reads per category — cost if wrong: totals change meaning under a filter.
- Task 8: Ruling: the implementer does only Step 1 (README „Besorolás” + final checks); [deploy], the production budget:categorize run and the owner check are controller steps after the final review and the owner's OK — same split as plan 1; SSH and the push stay with the controller — cost if wrong: none.
- Final: Ruling (re-grade): the T7 deferred minor "uncategorizedCount test misses a visible item whose only uncategorized part is hidden" enters the fix pass — it is the only new member-visible count without a leak guard — cost if wrong: one fixture line.
- Final: Ruling (declined-to-judge): sequential account ids in member props and ?account= stay for now — plan 2 covered transactions only; an id gap could hint that a hidden account exists; the member is not onboarded yet — moved to the next plan — cost if wrong: the member could infer a hidden account from an id gap.
- Final: Ruling (declined-to-judge): her own transfer leg labelled „Átvezetés” when its peer is a hidden admin leg stays as plan 1's M4, owner decision — cost if wrong: a hint that a transfer partner exists.
- Final: Ruling (declined-to-judge): category names visible to the member — by design (shared category tree) — cost if wrong: none.
- Final: Ruling (declined-to-judge): deploy/migration ordering is plan 1 code and fine (pre-deploy dump, migrate in entrypoint) — cost if wrong: none.
- Final: Ruling (declined-to-judge): concurrent edits are last-writer-wins — two-person household — cost if wrong: a rare lost edit.
- Final: Ruling (declined-to-judge): runtime/360 px rendering — covered by the implementers' browser checks and the owner's phone check at Task 8 — cost if wrong: a layout fix.
- Ruling: bank connections get public ids together with accounts — connection ids reach the member in /banks props and the shared bankAlerts, and a gap would reveal the same thing — cost if wrong: one more column.
- Ruling: admin-only pages (categories, rules, users, the rule form's account list) keep sequential ids — only the admin sees them — cost if wrong: none for the member.
- Ruling: no extra whole-branch review after Tasks 9–10; instead Task 10's task review runs on opus with the leak focus, Task 9's on sonnet — both are small, specified deltas after a clean final review — cost if wrong: a leak only a broader review would catch.
- Ruling: Tasks 9–10 shipped without a further whole-branch review — Task 10's opus review covered the leak sweep across the code, not only its diff — cost if wrong: a leak a broader review would have caught.

## Deferred minors

- Task 1: minor (deferred): CategoryController::destroy moves parts through the Eloquent builder, so parts' updated_at is bumped.
- Task 1: minor (deferred): sibling-name uniqueness is PHP-only (no DB constraint); a concurrent child insert during destroy would give an FK 500.
- Task 1: minor (deferred): index.tsx deleteErrors not cleared when the target changes or the confirm is cancelled.
- Task 1: minor (deferred): CategoryController::move computes $from±1 before the $from === false guard (correct, reads oddly).
- Task 2: minor (deferred): backfill test uses 3 rows, no chunk boundary above 500.
- Task 2: minor (deferred): the migration backfills with the live CounterpartyKey class; a later change of the lists needs its own re-key step (budget:categorize does not re-key).
- Task 2: minor (deferred): CounterpartyKey substr may cut mid-token before rtrim (key is at most 3 tokens, so harmless).
- Task 3: minor (deferred): deleting a category used only by rules toasts „Kategória törölve.” without saying its rules moved.
- Task 3: minor (deferred): pre-existing — transaction_parts.transaction_id has no index (Postgres does not index FKs); TransferDetector's has('parts','=',1) and the visibility scopes would benefit.
- Task 3: minor (deferred): CategorizationRule::matches() re-folds pattern and subject per rule × candidate; every automatic part is re-evaluated on each sync and in the category-delete request — cost grows with data; fold once per transaction/rule.
- Task 3: minor (deferred): backend texts mention only items: the move_to message „…hová kerüljenek a tételei.” for a rules-only category, and the toast „Kategória törölve.” without the moved rules.
- Task 3: minor (deferred): the delete confirm reads „0 tétel és 1 szabály használja…” when one count is zero.
- Task 3: minor (deferred): no test for learning from an older visible source when the newest manual part is hidden (fails closed if it regresses, no leak).
- Task 3: minor (deferred): category destroy commits before the categorizer rerun; a throw there gives a 500 after a successful delete.
- Task 4: minor (deferred): the mismatch error truncates fillér (intdiv) while the list's formatHuf rounds; a converted EUR item shows -4 152 Ft in the list but -4 151 Ft in the error.
- Task 4: minor (deferred): the visible-total check runs outside the write transaction without a lock; an admin hiding a part between her validation and write leaves parts not adding up.
- Task 4: minor (deferred): test gaps — „Mentve.” toast; categorized_by null for a part without category; admin replacing a transaction that has a hidden part; parts-route 404 for a hidden account; transfer null beneficiary.
- Task 4: minor (deferred): TransactionPartsController $kept builder evaluated after the delete reads oddly; member's new parts start at sort 1 when nothing is hidden.
- Task 4: minor (deferred): TransactionPartsRequest expectedTotal() public but internal; authorize() always true.
- Task 4: minor (deferred): report says 10 tests, file has 11; test_malformed_public_id_is_404 likely passed in RED (still guards whereUuid).
- Task 5: minor (deferred): RuleController::formOptions() uses the request() helper instead of a passed User.
- Task 5: minor (deferred): RuleRequest exists('accounts'|'users') without the visibleTo/active filter of the form options; editing a rule whose beneficiary user became inactive shows an empty select.
- Task 5: minor (deferred): test_member_props_never_carry_rules fires the GET twice and matches generic substrings (hides/pattern/rules).
- Task 5: minor (deferred): no tests for update validation, the non-numeric id 404 on edit/update, or rule tie renumbering.
- Task 5: minor (deferred): form.tsx re-registers form.transform on every submit.
- Task 6: minor (deferred): the transaction note is shared with the member on any visible row; an admin note about a hidden part would show (notes are shared by design in the spec — mention to the owner).
- Task 6: minor (deferred): saving a part with an inactive beneficiary fails Task 4's active-only validation until another is picked.
- Task 6: minor (deferred): read-only first-part input keeps a dead onChange (transaction-editor.tsx:494-498).
- Task 6: minor (deferred): no component tests for the editor (manual 360×740 + desktop check only).
- Task 7: minor (deferred, flag to final review as a leak guard): the uncategorizedCount test does not cover a visible transaction whose only uncategorized part is hidden — removing $parts->visibleTo($user) would still pass.
- Task 7: minor (deferred): withQueryString() echoes raw input (e.g. the member's hidden=1) into pagination URLs; append the normalized filters instead.
- Task 7: minor (deferred): TransactionFilters::applyToParts leaves visibleTo to the caller (docblock only).
- Task 7: minor (deferred): the category select shows „Minden kategória” for an unknown active id while the list is empty.
- Task 7: minor (deferred): filtersOpen re-initialises on every visit, so changing month/account collapses an open filter row.
- Task 7: minor (deferred): app-sidebar calls usePage() twice and repeats URL parsing.
- Task 7: minor (deferred): ~60 lines of filter-row JSX inline in the page; a FilterRow component would read better.
- Task 7: minor (deferred): coverage — category+beneficiary same-part, beneficiary=shared total, no JS tests for the badge/active state; array_reverse in a test.
- Task 8: minor (deferred): README „megosztott tételeket” is ambiguous (Közös vs több részre bontott); learning's visibility scoping not mentioned; „mint a fenti parancsok” only matches budget:sync.
- Final: minor (deferred): learning on the admin's own visible items can use his hidden manual parts (plan-mandated by the Task 3 test) — owner decision.
- Final: minor (deferred): transaction note shown on partly hidden admin rows — owner decision / hint.
- Final: minor (deferred): CategoryController::update never reruns the Categorizer; manual parts in a category changed from expense to income keep their beneficiary.
- Final: minor (deferred): category routes lack whereNumber; /admin/categories/abc gives a 500 (admin only).
- Final: minor (deferred): editing a transfer leg into another category leaves transfer_peer_id on both legs and the peer still „Átvezetés”.
- Final: minor (deferred): full Categorizer run is synchronous on every rule save/move/delete and re-folds per rule×candidate; chunk whereKey($ids) below Postgres' 65 535 bind parameters.
- Final: minor (deferred): TransferDetector pairing is quadratic and now sees every automatic single-part item as a leg.
- Final: minor (deferred): learning ignores direction (a credit can learn an expense category).
- Final: minor (deferred): a member split can push a transaction past 10 parts; the admin then cannot save it.
- Final: minor (deferred): deleting every non-system category lets the next deploy's budget:seed-categories reseed the starting list.
- Final: minor (deferred, revisit soon): no re-key path for counterparty_key when the word lists change; transaction_parts.transaction_id index missing.
- Final: minor (deferred): hide() converts rule/learned parts to manual even on a repeat hide.
- Task 9: minor (deferred): the (int)(bool) casts for the hidden-class array key could be a plain ternary (cosmetic).
- Task 10: minor (deferred): the props walk rejects only id/accountId/connectionId; a future *_id key on an account/connection node would slip through.
- Task 10: minor (deferred): BankLinkTest hidden-account 404 does not compare the body with a random uuid's.
- Task 10: minor (deferred): test name test_non_numeric_ids_in_routes_are_404 is stale (both routes are uuid routes now).
- Task 10: minor (deferred): test_member_props_never_contain_hidden_data could also assert the hidden account's public_id is absent.
- Task 10: minor (deferred): the route-file guard is textual; it would not catch $router->bind( or an aliased facade.
