# Rule Matches ("eye") Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An eye button on each rule opens the Tételek list filtered to every item the rule's conditions match, with a banner (rule text, counts, edit and clear buttons) and one status badge per row.

**Architecture:**

- A new `App\Categorization\RuleMatches` service walks all transactions in PHP with `CategorizationRule::matches()` and gives each matching transaction one status. The service mirrors the Categorizer's first-match-wins order.
- `TransactionController::index` takes an admin-only `rule` query parameter and narrows the existing scope to the matched ids. It sends a `rule_filter` prop and a per-row `rule_match`.
- The rule editor takes a `back` parameter, so saving returns to the filtered list.

**Tech Stack:** Laravel 13 / PHP 8.4, Inertia 3, React 19 + TS, Tailwind 4, Wayfinder, Postgres 18, PHPUnit, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-30-penz-rule-matches-design.md`

## Global Constraints

- UI copy is Hungarian, exactly as written here. Code, identifiers and commits are English. Commit trailer: `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- The `rule` parameter exists only for the admin. For a member it is ignored completely: no `rule_filter` prop, no `rule_match` on rows, no 404, and the list is unfiltered.
- An admin with a `rule` value that is not all digits, or names no rule, gets a 404.
- Matching is exactly `CategorizationRule::matches()`; do not reimplement folding in SQL. Rule order is `sort`, then `id`, the same as the Categorizer.
- Badge labels:

    | status       | label           |
    | ------------ | --------------- |
    | `split`      | `bontott`       |
    | `transfer`   | `átvezetés`     |
    | `manual`     | `kézzel`        |
    | `other_rule` | `másik szabály` |
    | `no_effect`  | `nem hat`       |
    | `this_rule`  | `ez a szabály`  |

- Banner counts cover all of the rule's matches over the whole period and every account, independent of the other filters. Wording: `Összesen N tétel illik rá`.
- The breakdown line lists the non-zero statuses in the table order above, reversed: `ez a szabály` first. The format is `20 ez a szabály · 2 másik szabály · 1 kézzel`. It is shown only when not every match is `this_rule`.
- The eye button: lucide `Eye`, `aria-label="Találatok"`, placed before the pencil. Its link: transactions index with query `{ rule: id, month: 'all' }`.
- `back` is honoured only when it is a string that starts with `/transactions` followed by end of string or `?`, contains no `\`, and does not start with `//`. Otherwise the code behaves as if there were no `back`.
- 390 px wide screens must stay readable: the banner wraps, and buttons are at least 44 px tall on mobile (`h-11 sm:h-10`, as on the page today).
- Five checks before done:
    1. `php artisan test`
    2. `composer types:check`
    3. `php artisan wayfinder:generate --with-form` + `npm run types:check`
    4. `npm run check`
    5. `npm run test:js`

    Run them via `cd /f/myProjects/Penz && docker compose exec -T app <cmd>`; the JS tests also run in the app container.

## Review Focus

1. **A member who adds `?rule=5` by hand.** They see their normal list, and nothing reveals that rules exist. Tested in Task 2.
2. **An admin who changes month, account or a filter while the rule filter is on.** The rule filter stays. Pagination links keep it too: `withQueryString` does that. The front end's `go()` must carry `rule`. Tested in Task 3 (`rule-query` unit) and Task 2 (pagination URL).
3. **A `back` value that points off-site or elsewhere** (`//evil.example`, `https://evil.example/transactions`, `/transactionsX`, `/admin/rules`). Saving lands on the rules index. Tested in Task 2.
4. **A rule that matches nothing.** The banner reads `Összesen 0 tétel illik rá` with no breakdown, and the list shows `Nincs tétel.`. Tested in Task 2 (props) and visible in Task 3.
5. **Two rules with the same `sort`.** The one with the lower id counts as "feljebb", the same as in the Categorizer. Tested in Task 1.

---

### Task 1: RuleMatches service

**Files:**

- Create: `app/Enums/RuleMatchStatus.php`
- Create: `app/Categorization/RuleMatch.php`
- Create: `app/Categorization/RuleMatches.php`
- Test: `tests/Feature/Categorization/RuleMatchesTest.php`

**Interfaces:**

- Produces:
    - `enum RuleMatchStatus: string { Split = 'split'; Transfer = 'transfer'; Manual = 'manual'; OtherRule = 'other_rule'; NoEffect = 'no_effect'; ThisRule = 'this_rule'; }`
    - `final readonly class RuleMatch { public function __construct(public RuleMatchStatus $status, public ?int $otherRuleId = null) {} }`
    - `final class RuleMatches { public function for(CategorizationRule $rule): array }`. It returns `array<int, RuleMatch>`, keyed by transaction id and ordered by transaction id ascending. It covers every transaction in the database: the caller is the admin, who sees everything.

**Status, decided in this order for a transaction the rule matches:**

1. More than one part: `Split`.
2. The single part's `categorized_by` is `transfer`: `Transfer`.
3. The single part's `categorized_by` is `manual`: `Manual`.
4. A rule before this one in (`sort`, `id`) order matches and acts on the item: `OtherRule`, with that first rule's id. A rule acts on the item when `$owner->is_admin || ! $other->hides`, where the owner is the account's user.
5. This rule `hides` and the owner is not an admin: `NoEffect`.
6. Otherwise: `ThisRule`. This includes `learned`, null, and parts with no `categorized_by`.

- Load the rules once, ordered `sort`, `id`.
- Iterate `Transaction::query()->with(['parts:id,transaction_id,categorized_by', 'account.user:id,is_admin'])->lazyById(1000)`.

- [ ] **Step 1: Write the failing tests.** Use the factories as `RuleAdminTest` and `CategorizerTest` do: `Transaction::factory()->forAccount($account)`, plus `TransactionPart::factory()`. One test per case:
    - `test_lists_only_matching_transactions_keyed_by_id`: a "LIDL" rule and a "SPAR" item give no key for the SPAR item.
    - `test_split_transaction_is_split`: two parts.
    - `test_transfer_and_manual_parts`: `categorized_by` `transfer` gives `Transfer`, `manual` gives `Manual`.
    - `test_earlier_matching_rule_takes_it`:
        - rule A (sort 10, pattern `LID`) and rule B (sort 20, pattern `LIDL`);
        - for B: `OtherRule` with `otherRuleId === A->id`;
        - for A: `ThisRule`.
    - `test_equal_sort_lower_id_counts_as_earlier`: both sort 10; the lower id wins.
    - `test_earlier_hiding_rule_on_member_account_does_not_take_it`:
        - the earlier rule hides; the item is on the member's account;
        - for the later rule: `ThisRule`.
    - `test_hiding_rule_on_member_account_has_no_effect`: the rule hides; the item is on the member's account; result `NoEffect`.
    - `test_learned_and_uncategorized_count_as_this_rule`.
    - `test_empty_operator_rule_matches_items_without_text`: field `any`, operator `empty`.
- [ ] **Step 2: Run them and see them fail.** Run: `docker compose exec -T app php artisan test --filter=RuleMatchesTest`. Expected: FAIL (classes missing).
- [ ] **Step 3: Implement** the enum, `RuleMatch` and `RuleMatches::for()`. The class docblock says it mirrors the Categorizer's first-match-wins order.
- [ ] **Step 4: Run them again.** Expected: PASS. Then run `composer types:check`. Expected: OK.
- [ ] **Step 5: Commit.** Message: `feat: find the items a rule matches and why each is categorized the way it is`.

### Task 2: Rule filter on the list and the `back` return

**Files:**

- Create: `app/Support/RuleRow.php`. Move the row array from `RuleController::index` here, unchanged.
- Modify: `app/Http/Controllers/Admin/RuleController.php`:
    - `index` uses `RuleRow`;
    - `edit` passes `back`;
    - `update` honours `back`.
- Modify: `app/Http/Controllers/TransactionController.php`
- Test: `tests/Feature/Transactions/TransactionListTest.php`, `tests/Feature/Admin/RuleAdminTest.php`

**Interfaces:**

- Consumes: `RuleMatches::for()`, `RuleMatch`, `RuleMatchStatus` (Task 1).
- Produces:
    - `RuleRow::from(CategorizationRule $rule): array`. Same keys as today's rules index row: `id, field, operator, pattern, account_name, direction, amount_min_huf_minor, amount_max_huf_minor, category_name, beneficiary, beneficiary_user_name, hides`. The caller eager-loads `category`, `account` and `beneficiaryUser`.
    - Transactions props:
        - `filters.rule`: the id as a string, or `''`.
        - `rule_filter`: `null`, or `{ rule: RuleRow, total: int, counts: Record<status, int> }`. `counts` holds non-zero statuses only.
        - Each row gets `rule_match: { status: string, other_rule_id: int|null }`, only when `rule_filter` is set.
    - Rule edit props: `back: string|null` (sanitised). The update request reads an optional `back` input (sanitised the same way) and redirects there; otherwise it goes to `admin.rules.index`. The toast is unchanged.
    - Sanitiser: `private static function safeBack(mixed $value): ?string` in `RuleController`. Rule from Global Constraints.

**TransactionController:**

- Admin and non-empty `rule`: digits only (at most 18 characters, as in `TransactionFilters::id`), else 404; `CategorizationRule::findOrFail`.
- Compute `$matches = RuleMatches::for($rule)`.
- Add `->whereIn('id', array_keys($matches))` inside `$inScope`, so the list and the spending total both narrow.
- With no matches, use `whereRaw('false')`.

- [ ] **Step 1: Write the failing tests** in `TransactionListTest`:
    - `test_rule_filter_lists_only_matching_items`.
    - `test_rule_filter_props_carry_rule_total_and_counts`:
        - three matches: two `this_rule`, one `manual`;
        - expect `rule_filter.total === 3`;
        - expect `counts === ['this_rule' => 2, 'manual' => 1]`;
        - expect each row's `rule_match.status`.
    - `test_rule_filter_total_ignores_other_filters`: a month filter narrows the list but not `total`.
    - `test_rule_filter_with_no_matches`: `total === 0`, `counts === []`, empty data.
    - `test_rule_filter_spending_counts_only_matches`.
    - `test_rule_filter_keeps_rule_in_pagination_links`: with 101 matches, `next_page_url` contains `rule=`.
    - `test_invalid_or_missing_rule_is_404_for_admin`: `abc` and `999999`.
    - `test_member_rule_parameter_is_ignored`: 200, `rule_filter` null, rows have no `rule_match` key, unfiltered.
- [ ] **Step 2: Write the failing tests** in `RuleAdminTest`:
    - `test_edit_passes_sanitised_back`: valid `/transactions?rule=3&month=all` is kept; `//evil.example` becomes null.
    - `test_update_redirects_to_back`.
    - `test_update_ignores_unsafe_back`: data set of `//evil.example`, `https://evil.example/transactions`, `/transactionsX`, `/admin/rules`, `/transactions\\evil`; each redirects to the rules index.
    - `test_rules_index_rows_unchanged`: the same keys as before.
- [ ] **Step 3: Run the tests and see them fail.** Run: `php artisan test --filter='TransactionListTest|RuleAdminTest'`. Expected: the new tests FAIL.
- [ ] **Step 4: Implement** `RuleRow`, the controller changes and `safeBack`.
- [ ] **Step 5: Check.** Run the filtered tests, then the full `php artisan test` and `composer types:check`. Expected: all PASS / OK.
- [ ] **Step 6: Commit.** Message: `feat: filter the transactions list by a rule's matches and return there after editing it`.

### Task 3: Eye button, banner, badges, form `back`

**Files:**

- Create: `resources/js/lib/rule-text.ts` and `resources/js/lib/rule-text.test.ts`. Move `Rule`, the label maps, `beneficiaryLabel`, `conditions` and the sentence from `pages/admin/rules/index.tsx` here.
- Create: `resources/js/lib/rule-query.ts` and `resources/js/lib/rule-query.test.ts`.
- Modify: `resources/js/pages/admin/rules/index.tsx`: import from `rule-text`; add the eye button.
- Modify: `resources/js/pages/transactions/index.tsx`: banner, badges, `rule` in `go()`.
- Modify: `resources/js/pages/admin/rules/form.tsx`: `back` prop; send it with update; `Mégse` goes to `back ?? index()`.

**Interfaces:**

- Consumes: the Task 2 props (`filters.rule`, `rule_filter`, `rule_match`, `back`).
- Produces:
    - `export type Rule` (moved), `ruleSentence(rule: Rule): string`, `ruleConditions(rule: Rule): string[]`, `RULE_MATCH_LABEL: Record<RuleMatchStatus, string>`, `RULE_MATCH_ORDER: RuleMatchStatus[]` (`this_rule, other_rule, manual, transfer, split, no_effect`), `ruleBreakdown(counts): string`.
    - `ruleSentence` gives exactly today's text without the `→` part. For example: `Ha a partner tartalmazza: „LIDL”` and `Ha a partner és a közlemény is üres`. The index renders `{ruleSentence(rule)} → {category}{, beneficiary}` as now.
    - `buildListQuery(values): Record<string, string>` in `rule-query.ts`. It is the pure form of today's `go()` query building, plus `rule` when non-empty. `go()` calls it.

**UI:**

- **Banner:** a bordered box under the heading.
    - Line 1: `Szabály: {ruleSentence} → {category_name}`.
    - Line 2: `Összesen N tétel illik rá`, plus ` · {ruleBreakdown}` when any status other than `this_rule` is present.
    - Buttons:
        - `Szabály szerkesztése`: links to `edit(rule.id, { query: { back: <current url> } })`. The current url is `usePage().url`.
        - `Szűrő törlése`: calls `go({ rule: '' })`.
- **Row badge:** after the category badges, `Badge variant="outline"` with `RULE_MATCH_LABEL[status]`. For `other_rule` the badge is a `Link` to the same list with `rule: other_rule_id`, `month: 'all'`. Place the link outside the row's open-editor button, as a sibling, so it does not open the editor.

- [ ] **Step 1: Write the failing Vitest tests:**
    - `rule-text.test.ts`:
        - `ruleSentence` for contains, equals, and empty with each field;
        - `ruleBreakdown({this_rule: 20, other_rule: 2, manual: 1}) === '20 ez a szabály · 2 másik szabály · 1 kézzel'`;
        - `ruleBreakdown({}) === ''`.
    - `rule-query.test.ts`:
        - `rule` kept when other values change;
        - dropped when `''`;
        - `hidden` only for the admin (today's behaviour).
- [ ] **Step 2: Run them and see them fail.** Run: `npm run test:js`. Expected: the new tests FAIL.
- [ ] **Step 3: Implement** the libs and the three pages.
- [ ] **Step 4: Run the checks:**
    1. `php artisan wayfinder:generate --with-form`
    2. `npm run types:check`
    3. `npm run check` (use `npm run check:fix` first if it fails on formatting)
    4. `npm run test:js`

    Expected: all OK / PASS.

- [ ] **Step 5: Browser check** in dev (390 px, as devadmin). On the Szabályok page:
    - the eye opens the filtered list;
    - the banner and badges show;
    - the `másik szabály` link jumps to the winning rule;
    - `Szabály szerkesztése` → Mentés returns to the filtered list with the toast;
    - `Szűrő törlése` clears only the rule;
    - no console errors.
- [ ] **Step 6: Commit.** Message: `feat: rule matches view with an eye button, banner and status badges`.
