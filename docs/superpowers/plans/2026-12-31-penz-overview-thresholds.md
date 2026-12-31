# Plan 3a – Áttekintés, income on Tételek, thresholds – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An Áttekintés home page (month spending by main category, donut, compare toggle, threshold bars), an income total and type filter on Tételek, and per-user spending thresholds with warning/exceeded web pushes.

**Architecture:** Live aggregation over the existing `visibleTo` scopes (no summary tables). A shared `PartKind` defines expense/income/transfer parts once; `MonthlySpending` + `Coverage` (in `app/Reports`) compute per-month, per-main-category sums and complete months; `ThresholdChecker` reuses them and records sent pushes. Recharts draws the donut.

**Tech Stack:** Laravel 13, PHP 8.4, Postgres 18, Inertia 3, React 19, TS, Tailwind 4, Wayfinder, laravel-notification-channels/webpush, Recharts (new).

**Spec:** `docs/superpowers/specs/2026-12-31-penz-overview-thresholds-design.md` (Hungarian; binding). Main spec: `docs/superpowers/specs/2026-12-21-penz-design.md`.

## Global Constraints

- Every amount, count, percentage, month list and push MUST be computed through `Transaction::visibleTo($user)` / `TransactionPart::visibleTo($user)`. The member never learns anything about hidden parts, hidden accounts or rows inside the 24 h delay (`visible_to_member_at`).
- Month = calendar month in `Europe/Budapest` by `transactions.booked_on`.
- Amounts are integers in HUF minor units (`amount_huf_minor`, 1 Ft = 100). UI uses `formatHuf` (`resources/js/lib/money.ts`).
- Expense = parts in `CategoryType::Expense` categories + uncategorized parts with `amount_huf_minor < 0`, sign flipped (positive = spent). Income = parts in `CategoryType::Income` categories + uncategorized parts with `amount_huf_minor > 0`. Transfer = parts in `CategoryType::Transfer` categories. A refund in an expense category lowers expense; it is never income.
- Main-category rollup: a subcategory's parts count toward its parent. Uncategorized expense is its own bucket, key `0`, label „Besorolatlan”.
- UI text Hungarian; code, identifiers, commits English. Commit trailer `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- No real bank data anywhere in tests or fixtures: invented names only.
- Push copy (exact):
    - warning: `{name}: a havi célösszeg {pct}%-ánál jársz ({sum} / {limit})`
    - exceeded: `{name}: túllépted a havi célösszeget ({sum} / {limit})`
    - `{name}` is the category name, followed by ` (saját)` for scope `mine`; `{sum}`/`{limit}` formatted `241 300 Ft` (regular spaces as thousands separator, no decimals, rounded half away from zero to whole forints).
    - push title `Budget`, data url `/?month=YYYY-MM`.
- Warning percent: per user, default 80, valid 50–99, `null` = off.
- Checks run from the five checks in the repo: `php artisan test`, `composer types:check`, `php artisan wayfinder:generate --with-form` + `npm run types:check`, `npm run check`, `npm run test:js` (all via `docker compose exec -T app …` from `/f/myProjects/Penz`). Use `npm run check:fix` to format.

## Review Focus

1. **Member with a hidden admin account / hidden part / delayed row:** every Áttekintés number, the incomplete-month flag, the threshold bar and the push amount must equal the visible-only computation. Tested in Tasks 1, 4, 5.
2. **Months with an account missing (CIB starts later than Revolut):** must show „nincs elég adat”, never 0 % or a fake drop, and be excluded from the 12-month average. Tested in Tasks 1 and 5.
3. **Jumping straight past the threshold in one sync:** only the exceeded push goes, and no warning follows later that month. Tested in Task 4.
4. **Category deleted or moved under another while thresholds point at it:** thresholds move to the new main category, the duplicate (same user + scope) is dropped, nothing crashes. Tested in Task 3.
5. **A threshold-check failure during sync / save:** must not break the sync or the user's save (logged via `report()`). Tested in Task 4.

---

### Task 1: Spending core – `PartKind`, `MonthlySpending`, `Coverage`

**Files:**

- Create: `app/Reports/PartKind.php`, `app/Reports/MonthlySpending.php`, `app/Reports/Coverage.php`
- Modify: `app/Http/Controllers/TransactionController.php` (`spending()` uses `PartKind::expense`)
- Test: `tests/Feature/Reports/MonthlySpendingTest.php`, `tests/Feature/Reports/CoverageTest.php`

**Interfaces – Produces:**

- `enum App\Reports\PartKind: string { case Expense = 'expense'; case Income = 'income'; case Transfer = 'transfer'; public function apply(Builder $parts): void; public static function tryFromQuery(mixed $value): ?self }` — `apply` narrows a `TransactionPart` query (qualified columns, joins-free via `whereHas('category', …)` / `whereNull('category_id')`) per Global Constraints. `tryFromQuery` accepts only the three exact strings.
- `final class App\Reports\MonthlySpending`:
    - `public function byMainCategory(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $beneficiaryUserId = null): array` → `array<string, array<int, int>>`: month `Y-m` → (main category id, or `0` for uncategorized) → expense in minor units (positive = spent; may be negative after refunds). Covers whole months from `$from`'s month to `$to`'s month inclusive; months with no parts are absent. `$beneficiaryUserId` non-null = only parts whose `beneficiary_user_id` equals it („csak az enyém”). One SQL query (group by month and `coalesce(categories.parent_id, categories.id)`).
    - `public function totals(User $user, CarbonImmutable $month): array` → `array{expense: int, income: int}` for that month.
- `final class App\Reports\Coverage`:
    - `public function startOf(User $user): array` → `array<int, CarbonImmutable>` account id → earliest `booked_on` date, for every **tracked** account visible to the user (`Account::visibleTo($user)->where('is_tracked', true)`), computed from **all** of that account's transactions (hidden parts included — it is a date, not an amount; the account itself is visible). Accounts without transactions are ignored.
    - `public function isComplete(User $user, CarbonImmutable $month): bool` — true iff the month has ended (before the current Budapest month) and every start in `startOf` is `<=` the month's first day; false if there are no covered accounts.
    - `public function earliestMonth(User $user): ?CarbonImmutable` — first day of the month of the earliest visible transaction (`Transaction::visibleTo`), null if none.

- [ ] **Step 1: Write failing tests** (`MonthlySpendingTest`), invented data, admin + member + accounts as in `tests/Feature/Transactions/TransactionListTest.php` setUp:
    - `test_expense_rolls_subcategories_into_their_main_category_and_keeps_uncategorized_apart`: Élelmiszer (main) −10 000 Ft, its child −5 000 Ft, uncategorized debit −2 000 Ft, uncategorized credit +3 000 Ft, income-category +50 000 Ft, transfer −20 000 Ft in 2026-11 → `[ '2026-11' => [élelmiszerId => 1500000, 0 => 200000] ]`; `totals()` → `['expense' => 1700000, 'income' => 5300000]`.
    - `test_refund_in_an_expense_category_lowers_expense_and_is_not_income`: −10 000 and +4 000 in Élelmiszer → 600000; income 0.
    - `test_member_sees_no_hidden_part_hidden_account_or_delayed_row`: same month: a visible admin part −1 000, a hidden part −2 000, a part on a hidden admin account −4 000, a row with `visible_to_member_at` in the future −8 000 → member gets 100000, admin gets 1500000.
    - `test_mine_scope_counts_only_parts_for_that_beneficiary`: parts with beneficiary admin −1 000, member −2 000, null (közös) −4 000 → `beneficiaryUserId: admin` gives 100000.
    - `test_months_are_budapest_calendar_months_by_booked_on`: rows on 2026-10-31 and 2026-11-01 land in separate months.
- [ ] **Step 2:** `CoverageTest`:
    - `test_month_is_complete_only_when_every_tracked_account_started_by_its_first_day`: account A first row 2025-12-29, account B first row 2026-06-01 → 2026-05 false, 2026-06 true, 2026-07 true; current month false.
    - `test_untracked_accounts_do_not_count`: B untracked → 2026-05 true… (A started 2025-12-29 → 2026-01 true).
    - `test_member_ignores_hidden_admin_account`: hidden admin account starting 2026-06-01 does not make 2026-05 incomplete for the member, but does for the admin.
    - `test_hidden_parts_still_set_the_start_of_a_visible_account`: the account's earliest row is fully hidden → its date is still the start.
- [ ] **Step 3:** Run `docker compose exec -T app php artisan test tests/Feature/Reports` → FAIL (classes missing).
- [ ] **Step 4:** Implement the three classes. Refactor `TransactionController::spending()` to use `PartKind::Expense->apply(...)` (behaviour unchanged).
- [ ] **Step 5:** Run `php artisan test tests/Feature/Reports tests/Feature/Transactions` → PASS.
- [ ] **Step 6:** Commit `feat: monthly spending by main category, income totals and month coverage`.

### Task 2: Tételek – income total and type filter

**Files:**

- Modify: `app/Support/TransactionFilters.php`, `app/Http/Controllers/TransactionController.php`, `resources/js/pages/transactions/index.tsx`, `resources/js/lib/rule-query.ts` (+ its test, if it builds the list query)
- Test: `tests/Feature/Transactions/TransactionListTest.php`

**Interfaces:**

- Consumes: `PartKind` (Task 1).
- Produces: `TransactionFilters::$type: ?PartKind` (constructor arg `type`, read from `?type=`), included in `hasPartFilter()` and `applyToParts()`. Props: `filters.type` (`''|'expense'|'income'|'transfer'`), `totals.income_huf_minor` (int) beside `totals.spending_huf_minor`.

- [ ] **Step 1: Failing tests:**
    - `test_income_total_counts_income_categories_and_uncategorized_credits_only`: income-category +50 000, uncategorized credit +3 000, refund +4 000 in Élelmiszer, transfer +20 000 → `totals.income_huf_minor` = 5300000; it follows the category/beneficiary/account/month filters like the spending total; member total excludes hidden/delayed.
    - `test_type_filter_lists_only_items_with_a_matching_visible_part`: one expense, one income, one transfer, one uncategorized credit row → `type=income` lists income + uncategorized credit, `type=transfer` lists the transfer, `type=expense` the expense; `type=bogus` lists all; `filters.type` echoes `''` for bogus.
    - `test_type_filter_combines_with_the_rule_filter` (admin, `rule=` + `type=`).
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement backend (`income()` beside `spending()`, sharing `$inScope` and filters).
- [ ] **Step 4:** Frontend: under „Kiadás ebben a hónapban: …” add „Bevétel ebben a hónapban: …” (all-months view: „Bevétel összesen: …”, mirroring the existing spending wording); add a „Típus” select (Mind / Csak kiadások / Csak bevételek / Csak átvezetések) beside the other filters, kept in the query like the others and reset by the page's existing filter-reset logic.
- [ ] **Step 5:** Run PHP tests + `npm run types:check` + `npm run check` + `npm run test:js` → PASS.
- [ ] **Step 6:** Commit `feat: income total and a type filter on the transactions list`.

### Task 3: Thresholds – storage, Küszöbeim page, category changes

**Files:**

- Create: migration `database/migrations/2026_12_31_000002_create_spending_thresholds_table.php` (+ `threshold_notifications`, + `users.threshold_warning_percent`), `app/Enums/ThresholdScope.php`, `app/Models/SpendingThreshold.php`, `database/factories/SpendingThresholdFactory.php`, `app/Http/Controllers/Settings/ThresholdController.php`, `app/Http/Requests/Settings/ThresholdRequest.php`, `resources/js/pages/settings/thresholds.tsx`, `app/Reports/ThresholdStatus.php`
- Modify: `routes/settings.php`, `resources/js/layouts/settings/layout.tsx` (nav „Küszöbeim” after „Értesítések”), `app/Models/User.php` (fillable/cast `threshold_warning_percent`, `thresholds()` hasMany), `app/Http/Controllers/Admin/CategoryController.php` (`destroy`, `update`)
- Test: `tests/Feature/Settings/ThresholdTest.php`, `tests/Feature/Admin/CategoryAdminTest.php` (add cases)

**Schema:**

- `spending_thresholds`: `id`, `user_id` FK cascade, `category_id` FK cascade, `scope` string (`household`|`mine`), `amount_huf_minor` bigint, timestamps, unique (`user_id`, `category_id`, `scope`).
- `threshold_notifications`: `id`, `spending_threshold_id` FK cascade, `month` char(7) `Y-m`, `kind` string (`warning`|`exceeded`), `created_at`; unique (`spending_threshold_id`, `month`, `kind`).
- `users.threshold_warning_percent` unsigned tinyint nullable, default 80.

**Interfaces – Produces:**

- `enum App\Enums\ThresholdScope: string { case Household = 'household'; case Mine = 'mine'; }`
- `SpendingThreshold` model: `user()`, `category()`, `notifications()` (hasMany `threshold_notifications`, a plain table – a tiny `ThresholdNotification` model is fine), casts `scope` → `ThresholdScope`, `amount_huf_minor` → int.
- `final class App\Reports\ThresholdStatus { public static function for(User $user, CarbonImmutable $month, MonthlySpending $spending): array }` → `list<array{id: int, category_id: int, category_name: string, scope: 'household'|'mine', amount_huf_minor: int, spent_huf_minor: int, is_expense: bool}>` for the user's thresholds (category not expense → `is_expense` false, `spent` 0). Used by the Küszöbeim page (Task 3), the checker (Task 4) and the overview bars (Task 5).
- Routes (auth, any user, own rows only – another user's threshold id → 404): `GET settings/thresholds` (`thresholds.edit`), `POST settings/thresholds` (`thresholds.store`), `PUT settings/thresholds/{threshold}` (`thresholds.update`), `DELETE settings/thresholds/{threshold}` (`thresholds.destroy`), `PATCH settings/thresholds/warning` (`thresholds.warning`, body `{enabled: bool, percent: int}`).
- Page props: `thresholds` (ThresholdStatus rows for the current month), `categories` (expense main categories `{id, name}` ordered by sort), `warning_percent` (int|null).
- Validation: `category_id` an expense **main** category; `amount` whole forints 1–100 000 000 (stored ×100); `scope` enum; duplicate (user, category, scope) → error on `category_id` „Erre a kategóriára ezzel a hatókörrel már van küszöböd.”; percent 50–99 when enabled.

- [ ] **Step 1: Failing tests** (`ThresholdTest`): CRUD happy path for admin and member; member cannot see/update/delete admin's threshold (404) and the page lists only own rows; validation cases above (subcategory, income category, 0, 100 000 001, duplicate); warning toggle stores `null` when disabled and the percent when enabled, rejects 49 and 100; `ThresholdStatus` returns spent for the current month using the threshold scope (mine counts only own-beneficiary parts) and member-visible amounts only.
- [ ] **Step 2: Failing tests** (`CategoryAdminTest`): deleting a category with thresholds moves them to the replacement's main category (replacement is a subcategory → its parent); a moved threshold colliding with an existing (same user + scope) one is deleted, the existing one stays, and its sent-notification rows go with it; re-parenting a childless main category under another moves its thresholds to the new parent with the same collision rule.
- [ ] **Step 3:** Run → FAIL.
- [ ] **Step 4:** Implement migration, models, factory, request, controller, routes, `ThresholdStatus`, category hooks (inside the existing transactions).
- [ ] **Step 5:** `settings/thresholds.tsx` in the settings layout: top card „Előjelzés a küszöb __%-ánál” with a switch/checkbox + number input + save; list of thresholds (category, „háztartás”/„csak az enyém”, bar `spent / amount` – same bar component Task 5 reuses, put it in `resources/js/components/threshold-bar.tsx`: props `{spent: number; amount: number; warningPercent: number | null}`; colour neutral below warning, warning colour from warning to 100 %, destructive above 100 %; text `148 900 Ft / 200 000 Ft`), „nem kiadás” note when `is_expense` false; add/edit form (category select, amount Ft, scope radio) and delete with confirm dialog. Mobile-first, 44 px tap targets.
- [ ] **Step 6:** Run the five checks → PASS. Commit `feat: per-user spending thresholds with a warning percent (Küszöbeim)`.

### Task 4: Threshold checker, pushes and triggers

**Files:**

- Create: `app/Reports/ThresholdChecker.php`, `app/Notifications/ThresholdReached.php`, `app/Console/Commands/CheckThresholdsCommand.php`
- Modify: `app/Support/Money.php` (add `formatHuf`), `routes/console.php`, `app/Console/Commands/SyncBanksCommand.php`, `app/Statements/Cib/CibStatementImport.php`, `app/Http/Controllers/TransactionPartsController.php`, `app/Http/Controllers/TransactionController.php` (`hide`), `app/Http/Controllers/Admin/RuleController.php` (`saved`, `destroy`, `reorder`), `app/Http/Controllers/Admin/CategoryController.php` (`destroy`, `update`), `app/Http/Controllers/Settings/ThresholdController.php` (`store`, `update`, `warning`)
- Test: `tests/Feature/Reports/ThresholdCheckerTest.php`, plus one trigger assertion per caller group in existing test files

**Interfaces:**

- Consumes: `MonthlySpending`, `ThresholdStatus`, `SpendingThreshold`, `ThresholdScope` (Tasks 1, 3).
- Produces:
    - `Money::formatHuf(int $minor): string` → e.g. `24130000` → `241 300 Ft` (regular spaces, rounded half away from zero to whole Ft, `-` sign for negatives).
    - `final class App\Reports\ThresholdChecker { public function run(): int }` — checks every active user's thresholds for the **current** Budapest month; returns pushes sent. Never throws: any exception is `report()`ed and `run()` returns what it sent so far. Callers call `app(ThresholdChecker::class)->run()` after their own work is committed.
    - `final class App\Notifications\ThresholdReached extends Notification` — `__construct(public string $kind /* 'warning'|'exceeded' */, public string $label, public int $spent, public int $limit, public int $percent, public string $month)`; `via` → `WebPushChannel`; copy per Global Constraints.
    - Command `budget:check-thresholds` (calls `run()`, prints `N értesítés`); scheduled `hourly()` with `withoutOverlapping(30)` and the same `appendOutputTo('/proc/1/fd/1')` as the others.
- Rules (spec): exceeded when `spent > amount`; warning when warning percent non-null and `spent * 100 >= amount * percent` and not exceeded; at most one of each per threshold per month; when exceeded is sent, also record warning as sent (no push); record even when the user has no push subscription; never re-send after a drop and re-cross or after the amount is raised that month; non-expense category → nothing.

- [ ] **Step 1: Failing tests** (`ThresholdCheckerTest`, use `Notification::fake()`):
    - `test_warning_then_exceeded_each_once_per_month`
    - `test_jumping_past_the_limit_sends_only_exceeded_and_no_later_warning`
    - `test_drop_and_recross_or_raised_limit_sends_nothing_new_that_month`
    - `test_new_month_starts_fresh`
    - `test_warning_off_sends_only_exceeded`
    - `test_member_push_uses_visible_amount_only` (hidden admin part would cross the member's household threshold → no push; amount in the push equals the visible sum)
    - `test_delayed_rows_count_once_visible` (row within 24 h → nothing; travel 25 h → push)
    - `test_mine_scope_label_and_sum` (label `Élelmiszer (saját)`)
    - `test_records_sent_even_without_subscription`
    - `test_exact_copy_and_url` (warning and exceeded bodies, title `Budget`, url `/?month=2026-12`)
    - `test_a_failure_is_reported_not_thrown` (e.g. bind a `MonthlySpending` mock that throws; `run()` returns 0, exception reported)
    - `Money::formatHuf` unit cases: `24130000` → `241 300 Ft`, `50` → `1 Ft`, `-89000` → `-890 Ft`.
- [ ] **Step 2: Failing trigger tests:** in the existing test files for sync command, CIB import, parts update, hide, rule store/update/destroy/reorder, category destroy/update, threshold store/update/warning: one assertion each that a crossing threshold produces a push after the action (fake notifications). Keep them small; one per file is enough where a file covers several routes.
- [ ] **Step 3:** Run → FAIL.
- [ ] **Step 4:** Implement; add the calls after each caller's committed work (sync: after the categorizer and new-transactions notifier; import: after its categorizer run).
- [ ] **Step 5:** Run the five checks → PASS. Commit `feat: warning and exceeded pushes for spending thresholds, checked after every change and hourly`.

### Task 5: Áttekintés page

**Files:**

- Create: `app/Http/Controllers/OverviewController.php`, `resources/js/pages/overview.tsx`, `resources/js/components/spending-donut.tsx`, `resources/js/lib/overview.ts` (+ `overview.test.ts`)
- Modify: `routes/web.php` (`/` → `OverviewController`, name `overview`; remove the redirect), `resources/js/components/app-sidebar.tsx` (first item „Áttekintés”, icon `LayoutDashboard`), `resources/css/app.css` (add `--chart-6`, `--chart-7` light + dark, and their `--color-chart-*`), `package.json` (`recharts`).
- Test: `tests/Feature/OverviewTest.php`

**Interfaces:**

- Consumes: `MonthlySpending`, `Coverage`, `ThresholdStatus` (Tasks 1, 3), `ThresholdBar` component (Task 3).
- Query: `?month=Y-m` (invalid/absent/future → current month; earlier than `Coverage::earliestMonth` → that month), `?compare=prev|year|avg` (anything else → `prev`).
- Props:
    - `month` `Y-m`, `prev_month` / `next_month` (`Y-m` or null at the ends), `compare`.
    - `is_complete` bool, `is_current` bool (show „hiányos adat: nem minden számla adata van meg erre a hónapra” when `!is_complete && !is_current`).
    - `totals` `{expense, income}`.
    - `baseline` `{available: bool, months: int}` — `prev`/`year`: available iff that month `isComplete`; `avg`: complete months among the 12 before `month`, available iff `months >= 3`.
    - `categories`: `list<{id: int, name: string, spent: int, baseline: int|null, thresholds: list<{scope, amount, spent}>}>` — every main category (and `0` „Besorolatlan”) with spending in the month or in the baseline, sorted by `spent` desc; `baseline` is the comparison month's value (or the average, rounded half away from zero), `null` when not available; thresholds only the viewer's own for that category (empty list = no bar).
    - `warning_percent` int|null.
- Frontend `lib/overview.ts`:
    - `donutSlices(categories, maxSlices = 6): {name, value}[]` — positive `spent` only, top 6 by spent, the rest summed into `Többi` (omitted when 0).
    - `delta(spent, baseline): {kind: 'na'|'same'|'up'|'down', amount: number, percent: number | null}` — `na` when baseline null; `percent` null when baseline is 0.

- [ ] **Step 1: Failing tests** (`OverviewTest`): month parsing and clamping; prev/next null at the ends; `prev` unavailable when the previous month is incomplete (second account starts later); `year` unavailable without last-year data; `avg` over complete months only with `months` reported, unavailable under 3; categories rollup + sort + baseline values; thresholds only the viewer's own; member props never include hidden/delayed amounts (compare admin vs member on the same data); `/` renders `overview` for both users. JS tests for `donutSlices` and `delta`.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement the controller (one `byMainCategory` call spanning the needed months, `Coverage` per baseline month) and the route/nav changes.
- [ ] **Step 4:** Implement `overview.tsx` mobile-first:
    - month stepper `‹ 2026. december ›` (Inertia links, preserve `compare`);
    - „Kiadás: …” / „Bevétel: …”;
    - donut (Recharts `PieChart`/`Pie` inner radius, colours `var(--chart-1..7)`, legend list with name, % and `formatHuf`; empty month → „Ebben a hónapban nincs kiadás.”);
    - compare select (Előző hónap / Tavaly ugyanez a hónap / 12 havi átlag (N hó));
    - category list rows: name, `formatHuf(spent)`, delta „▲ +12 400 Ft (+9%)” / „▼ …” / „= 0” / „nincs elég adat”; under it a `ThresholdBar` per own threshold (with scope label when two); whole row links to `/transactions?month=…&category=<id>` (`0` → `category=none`);
    - footer: uncategorized count link (shared `uncategorizedCount` prop) — bank alerts already show via the global `BankAlertBanner`, nothing extra.
- [ ] **Step 5:** Run the five checks → PASS. Browser check at 390 px on dev with invented data (controller does this). Commit `feat: Áttekintés home page with donut, comparison and threshold bars`.
