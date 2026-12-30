# Budget – Owner wishes after categorization (2026-12-30)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A rule can require that an item has no text; long pages get a „back to top” arrow; toasts stop covering buttons; each user gets one push after a sync that brought them new items, with an on/off switch.

**Architecture:**

- **„Üres” rule:** a third `RuleOperator` case, `Empty`. `CategorizationRule::matches()` treats it as „the selected text is missing after `TextFold::fold`”. `Any` + `Empty` means both partner and description are missing. The stored pattern is `''`.
- **Back to top:** one component in the shared sidebar layout, so every page has it. The page scrolls on `window`.
- **Toasts:** the shared `Toaster` moves to `top-center` with a 1.5 s duration.
- **New-items push:** `budget:sync` notes the highest transaction id before it fetches anything. After transfers and categorization, `NewTransactionsNotifier` counts, for each active user with the switch on, the transactions above that id that the user can see now (`Transaction::visibleTo`). An id, not `imported_at`: that is stored in whole seconds, so two runs in one second would count each other's items. It sends one `NewTransactionsSynced` push to each user whose count is at least 1. A `users.notify_new_transactions` column holds the switch.

**Tech Stack:** as in Plans 1–2: PHP 8.4, Laravel 13, Inertia 3, React 19, TypeScript, Tailwind 4, Wayfinder, Vite+, PostgreSQL 18, Docker Compose, `laravel-notification-channels/webpush`. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-30-penz-owner-wishes-design.md` (Hungarian, short). Its decisions are also in the main spec `docs/superpowers/specs/2026-12-21-penz-design.md` („Szabályok”, „Egyéb értesítések”, „Képernyők”). Read the short one first.

## Global Constraints

- **Paths and ports:**
    - The repo is `F:\myProjects\Penz`. `F:\myProjects\Activity` is read-only.
    - Every php/composer/artisan/npm command runs through Docker: `docker compose exec app <cmd>` (from Git Bash: `cd /f/myProjects/Penz && docker compose exec -T app <cmd>`).
    - Host ports: web 8081, Postgres 5434, Vite 5175.
- **Language and style:**
    - All UI text is Hungarian. Code identifiers, comments and commit messages are English.
    - Line endings are LF, files are UTF-8 (check new files with `file`). `composer lint` and `npm run check:fix` must leave the tree clean.
- **Branch:** work happens on branch `owner-wishes` (already created from `master` at `cf167e5`).
    - `master` changes only at the step marked **[deploy]**: fast-forward `master` to `owner-wishes` and push.
    - A push to `master` is a production deploy. The [deploy] step needs the owner's OK in the conversation first.
- **Commits:**
    - Never push outside the [deploy] step.
    - Trailer: `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
    - The repo-local git identity is already set.
- **Tests:**
    - They run on the Postgres database `budget_testing`, never SQLite.
    - Outside HTTP is always faked (`Http::fake`, `Notification::fake`).
- **Real bank data:**
    - It never enters the repo, tests, fixtures, logs or Claude's context. Test partners and descriptions are invented.
    - On the production DB Claude runs only structure and count queries.
    - Log lines carry error codes and ids, never amounts, names, descriptions or counterparty keys.
- **Push content** (spec „Hasznos tartalom”): a push carries only what its recipient can see in the app. The new-items push carries a count and a link, nothing else.
- **Visibility:** every count that reaches a member goes through `Transaction::visibleTo(User $user)`. No code filters hidden or delayed items on its own.
- **Server:** SSH/scp only to `root@37.120.160.252` with `-i ~/.ssh/gellerta_vps`. No other host, ever. Secrets are never printed.
- **The checks:** every task ends with all of these, then a local commit:
    1. `docker compose exec app php artisan test` green;
    2. `docker compose exec app composer types:check` green;
    3. `docker compose exec app php artisan wayfinder:generate --with-form`, then `docker compose exec app npm run types:check` green;
    4. `docker compose exec app npm run check` green;
    5. `docker compose exec app npm run test:js` green.

## Review Focus

1. **The member's count.** Her push must count only items she can see now: her own new items, never the admin's new items (24-hour delay) or hidden ones. Test: Task 3 `test_sync_pushes_each_user_the_count_they_can_see`.
2. **Whitespace and keys in „üres”.** A description of only spaces and line breaks is empty. A missing partner name with a partner key (made from the description) is not an empty partner. Test: Task 1 `test_empty_operator_matches_only_items_missing_that_text`.
3. **Switching a rule between „üres” and the others.** Saving „üres” stores no pattern even if one was sent. Switching back to „tartalmazza” without a pattern is a validation error, not a rule that never matches. Test: Task 1 `test_an_empty_text_rule_needs_no_pattern_and_stores_none`.
4. **A sync with nothing new.** A run that brings no new item, or only items already stored, sends no push. Test: Task 3 `test_no_push_when_nothing_new_arrived`.
5. **A broken push.** A failing push is logged with the user id and error class only, and the sync still finishes. Test: Task 3 `test_a_failing_push_is_logged_and_the_sync_still_succeeds`.

---

### Task 1: The „üres” rule condition

**Files:**

- Modify: `app/Enums/RuleOperator.php`, `app/Models/CategorizationRule.php`, `app/Http/Requests/Admin/RuleRequest.php`
- Modify: `resources/js/pages/admin/rules/form.tsx`, `resources/js/pages/admin/rules/index.tsx`
- Test: `tests/Feature/Categorization/CategorizerTest.php`, `tests/Feature/Admin/RuleAdminTest.php`

**Interfaces:**

- Produces: `RuleOperator::Empty` (value `'empty'`). The operator props of `admin/rules/index` and `admin/rules/form` may now be `'empty'`.

- [ ] **Step 1: Write the failing matcher test** in `CategorizerTest`, next to `test_fields_and_operators_select_what_is_compared`:

```php
public function test_empty_operator_matches_only_items_missing_that_text(): void
{
    $category = $this->expense('Hitel');
    $base = ['account_id' => $this->adminAccount->id, 'amount_minor' => -100000, 'amount_huf_minor' => -100000];
    $full = new Transaction($base + ['counterparty_name' => 'Kis Bolt Kft', 'counterparty_key' => 'KIS BOLT', 'description' => 'Ajándék csomag']);
    $noPartner = new Transaction($base + ['counterparty_name' => null, 'counterparty_key' => null, 'description' => 'Ajándék csomag']);
    $keyOnly = new Transaction($base + ['counterparty_name' => null, 'counterparty_key' => 'AJANDEK', 'description' => 'Ajándék csomag']);
    $blankDescription = new Transaction($base + ['counterparty_name' => 'Kis Bolt Kft', 'counterparty_key' => 'KIS BOLT', 'description' => " \n "]);
    $textless = new Transaction($base + ['counterparty_name' => '  ', 'counterparty_key' => null, 'description' => null]);
    $empty = fn (RuleField $field, Transaction $subject, string $pattern = ''): bool => (new CategorizationRule([
        'field' => $field, 'operator' => RuleOperator::Empty, 'pattern' => $pattern, 'category_id' => $category->id,
    ]))->matches($subject);

    foreach (RuleField::cases() as $field) {
        $this->assertFalse($empty($field, $full));
        $this->assertTrue($empty($field, $textless));
    }

    $this->assertTrue($empty(RuleField::Counterparty, $noPartner));
    $this->assertFalse($empty(RuleField::Description, $noPartner));
    $this->assertFalse($empty(RuleField::Any, $noPartner));

    // A key made from the description is a partner.
    $this->assertFalse($empty(RuleField::Counterparty, $keyOnly));

    $this->assertTrue($empty(RuleField::Description, $blankDescription));
    $this->assertFalse($empty(RuleField::Counterparty, $blankDescription));
    $this->assertFalse($empty(RuleField::Any, $blankDescription));

    // A stray stored pattern does not matter.
    $this->assertTrue($empty(RuleField::Any, $textless, 'LIDL'));
}
```

- [ ] **Step 2: Write the failing end-to-end test** in `CategorizerTest` (the owner's case: a textless monthly debit, a narrow amount band):

```php
public function test_textless_rule_with_an_amount_band_categorizes_only_the_textless_debit(): void
{
    $loan = $this->expense('Hitel');
    $this->rule($loan, '', [
        'field' => RuleField::Any, 'operator' => RuleOperator::Empty, 'direction' => Direction::Debit,
        'amount_min_huf_minor' => 9990000, 'amount_max_huf_minor' => 10010000,
    ]);
    $repayment = $this->item($this->adminAccount, null, ['amount_minor' => -10000000, 'description' => null]);
    $refund = $this->item($this->adminAccount, null, ['amount_minor' => 10000000, 'description' => null]);
    $shop = $this->item($this->adminAccount, 'Kis Bolt Kft', ['amount_minor' => -10000000]);
    $other = $this->item($this->adminAccount, null, ['amount_minor' => -5000000, 'description' => null]);

    $this->categorize();

    $this->assertSame($loan->id, $this->part($repayment)->category_id);
    $this->assertUncategorized($refund);
    $this->assertUncategorized($shop);
    $this->assertUncategorized($other);
}
```

- [ ] **Step 3: Run both and see them fail**

Run: `docker compose exec app php artisan test --filter='test_empty_operator_matches_only_items_missing_that_text|test_textless_rule_with_an_amount_band'`
Expected: FAIL. `RuleOperator::Empty` is undefined.

- [ ] **Step 4: Implement the matcher**
    - Add `case Empty = 'empty';` to `RuleOperator`.
    - In `CategorizationRule::matches()`, after the account, direction and amount checks, handle `Empty` before the pattern is folded:
        - `Counterparty`: `counterparties($transaction) === []`;
        - `Description`: `TextFold::fold($transaction->description) === ''`;
        - `Any`: both.
    - The other operators keep their current code, including „an empty folded pattern never matches”.
    - Update the enum's and `matches()`'s doc comments.

- [ ] **Step 5: Run both and see them pass**

Run: the Step 3 command. Expected: PASS.

- [ ] **Step 6: Write the failing request test** in `RuleAdminTest`:

```php
public function test_an_empty_text_rule_needs_no_pattern_and_stores_none(): void
{
    $admin = $this->admin();
    $category = $this->expense();
    $post = fn (array $overrides) => $this->actingAs($admin)->post(route('admin.rules.store'), $this->payload($category, $overrides));

    $post(['operator' => 'empty', 'pattern' => '', 'field' => 'any', 'amount_min' => '99 900', 'amount_max' => '100 100'])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.rules.index'));
    $rule = CategorizationRule::query()->sole();
    $this->assertSame(RuleOperator::Empty, $rule->operator);
    $this->assertSame('', $rule->pattern);

    // A pattern sent along with „üres” is dropped.
    $this->actingAs($admin)->put(route('admin.rules.update', $rule), $this->payload($category, ['operator' => 'empty', 'pattern' => 'LIDL']))
        ->assertSessionHasNoErrors();
    $this->assertSame('', $rule->refresh()->pattern);

    // Back to „tartalmazza” without a pattern is an error, and the rule stays as it was.
    $this->actingAs($admin)->put(route('admin.rules.update', $rule), $this->payload($category, ['operator' => 'contains', 'pattern' => '']))
        ->assertSessionHasErrors('pattern');
    $this->assertSame(RuleOperator::Empty, $rule->refresh()->operator);
}
```

- [ ] **Step 7: Run it and see it fail**

Run: `docker compose exec app php artisan test --filter=test_an_empty_text_rule_needs_no_pattern_and_stores_none`
Expected: FAIL with a `pattern` validation error on the first post.

- [ ] **Step 8: Implement the request change** in `RuleRequest`:
    - `pattern` becomes `[Rule::requiredIf(fn () => $this->input('operator') !== RuleOperator::Empty->value), 'nullable', 'string', 'max:100']`.
    - `ruleAttributes()` stores `''` as `pattern` when the operator is `Empty`, otherwise the trimmed pattern as today.
    - `test_store_validates` must stay green unchanged.

- [ ] **Step 9: Run the request test and the two rule test classes**

Run: `docker compose exec app php artisan test tests/Feature/Admin/RuleAdminTest.php tests/Feature/Categorization/CategorizerTest.php`
Expected: PASS.

- [ ] **Step 10: The form** (`admin/rules/form.tsx`):
    - `OPERATORS` gets `['empty', 'üres']`.
    - When `form.data.operator === 'empty'`:
        - the „Szöveg” input is `disabled` and not `required`;
        - the `any` option of „Mit vizsgáljon” reads `mindkettő` (the others stay `partner`, `közlemény`);
        - the hint under „Szöveg” reads „Üresnél csak azokra a tételekre illik, ahol a kiválasztott szöveg hiányzik.” in place of the accent hint.
    - The typed pattern stays in the form state, so switching back restores it. The server drops it on save.

- [ ] **Step 11: The list** (`admin/rules/index.tsx`):
    - `Rule['operator']` adds `'empty'`.
    - An `empty` rule reads „Ha {who} üres → {category}”, without quotes. `{who}` is „a partner”, „a közlemény”, or „a partner és a közlemény is” for `any`.
    - Other rules read as today.

- [ ] **Step 12: The checks** (Global Constraints, all five). Expected: all green.

- [ ] **Step 13: Commit**

```bash
git add app/Enums/RuleOperator.php app/Models/CategorizationRule.php app/Http/Requests/Admin/RuleRequest.php resources/js/pages/admin/rules tests/Feature/Categorization/CategorizerTest.php tests/Feature/Admin/RuleAdminTest.php
git commit -m "feat: rules can require that an item has no text"
```

---

### Task 2: Back to top, and toasts that stay out of the way

**Files:**

- Create: `resources/js/lib/back-to-top.ts`, `resources/js/lib/back-to-top.test.ts`, `resources/js/components/back-to-top.tsx`
- Modify: `resources/js/layouts/app/app-sidebar-layout.tsx`, `resources/js/components/ui/sonner.tsx`

**Interfaces:**

- Produces: `showsBackToTop(scrollY: number, viewportHeight: number): boolean` in `@/lib/back-to-top`; the `BackToTop` component (no props).

- [ ] **Step 1: Write the failing unit test** `resources/js/lib/back-to-top.test.ts`:

```ts
import { describe, expect, it } from 'vitest';
import { showsBackToTop } from './back-to-top';

describe('showsBackToTop', () => {
    it('stays hidden within the first screen', () => {
        expect(showsBackToTop(0, 800)).toBe(false);
        expect(showsBackToTop(800, 800)).toBe(false);
    });

    it('shows once the page is scrolled past one screen', () => {
        expect(showsBackToTop(801, 800)).toBe(true);
    });
});
```

- [ ] **Step 2: Run it and see it fail**

Run: `docker compose exec app npm run test:js`
Expected: FAIL, `./back-to-top` not found.

- [ ] **Step 3: Implement `showsBackToTop`** (true when `scrollY > viewportHeight`).

- [ ] **Step 4: Run it and see it pass**

Run: `docker compose exec app npm run test:js`
Expected: PASS.

- [ ] **Step 5: The component** `resources/js/components/back-to-top.tsx`, rendered once at the end of `AppSidebarLayout`'s content:
    - Shown only while `showsBackToTop(window.scrollY, window.innerHeight)`. It listens to `scroll` (passive) and `resize` on `window`, and checks once on mount.
    - The button uses the existing `Button` with `size="icon"`. It is round, has a shadow and a lucide `ArrowUp` icon, and shows no text.
    - `aria-label` and `title`: „Vissza a lap tetejére”.
    - Position: `fixed`, right 1rem, bottom `calc(1rem + env(safe-area-inset-bottom))`, `z-40`. An open sheet or dialog (z-50) covers it.
    - The click calls `window.scrollTo({ top: 0, behavior })`. `behavior` is `'smooth'` unless `prefers-reduced-motion: reduce`, then `'auto'`.

- [ ] **Step 6: Toasts.** In `components/ui/sonner.tsx`, set `position="top-center"` and `duration={1500}`.

- [ ] **Step 7: See it in the browser.**
    - Use the dev app at http://localhost:8081 with Playwright, phone-sized (390×844), as the dev admin.
    - On a long page (the Tételek list, „minden hónap”), scroll down. Check that `window.scrollY` grows and the arrow appears after one screen.
    - Tap the arrow: the page returns to the top and the arrow disappears.
    - Save something that flashes a toast, for example a rule. The toast appears top-center and is gone in about 1.5 s.
    - Expected: as described. If the page does not scroll on `window`, stop and report: the component must then listen on the real scroll container.

- [ ] **Step 8: The checks** (all five). Expected: all green.

- [ ] **Step 9: Commit**

```bash
git add resources/js/lib/back-to-top.ts resources/js/lib/back-to-top.test.ts resources/js/components/back-to-top.tsx resources/js/layouts/app/app-sidebar-layout.tsx resources/js/components/ui/sonner.tsx
git commit -m "feat: back-to-top arrow; short toasts at the top"
```

---

### Task 3: Push after a sync that brought new items

**Files:**

- Create: `database/migrations/2026_12_31_000001_add_notify_new_transactions_to_users_table.php`, `app/Notifications/NewTransactionsSynced.php`, `app/Banking/NewTransactionsNotifier.php`
- Modify: `app/Models/User.php`, `app/Console/Commands/SyncBanksCommand.php`, `app/Http/Controllers/Settings/NotificationController.php`, `routes/settings.php`, `resources/js/pages/settings/notifications.tsx`
- Test: `tests/Feature/Banking/BankSyncTest.php` (it has the `raw()`, `fakeTransactions()` and exchange-rate helpers), `tests/Feature/Settings/NotificationSettingsTest.php`

**Interfaces:**

- Consumes: `Transaction::scopeVisibleTo(User)`; the sequential `transactions.id` (only the sync inserts, and `withoutOverlapping` keeps it single).
- Produces:
    - column `users.notify_new_transactions` (boolean, not null, default `true`), fillable, cast to `bool`;
    - `NewTransactionsSynced(public readonly int $count)` on `WebPushChannel`:
        - title `Budget`;
        - body `"{$count} új tétel szinkronizálásra került"`;
        - data `['url' => '/transactions?month=all']`;
    - `NewTransactionsNotifier::notify(int $afterId): int`, the number of users it notified;
    - route `PATCH settings/notifications` named `notifications.update`, body `notify_new_transactions` (required boolean);
    - prop `notifyNewTransactions: boolean` on `settings/notifications`.

- [ ] **Step 1: Write the failing sync tests** in `BankSyncTest`:
    - Each test creates the owner it needs: an admin via `User::factory()->admin()`, a member via `User::factory()`.
    - Add a helper `connectionFor(User $owner, string $uid): Account`, like `connectionWithAccount` but with a given owner.
    - Every test calls `Notification::fake()` and runs `$this->artisan('budget:sync')->assertSuccessful()`.
    - Tests:
        - `test_sync_pushes_each_user_the_count_they_can_see`:
            - setup: the admin's account receives 1 new item, the member's account 2;
            - the admin gets exactly one `NewTransactionsSynced` with `count === 3`;
            - the member gets exactly one with `count === 2`, because the admin's item is still in its 24-hour delay.
        - `test_no_push_when_nothing_new_arrived`:
            - the first run has an empty `transactions` list, so `Notification::assertNothingSent()`;
            - then one item arrives and the run is repeated twice with the same fake: the second run sends nothing new, so exactly one push in total.
        - `test_users_who_turned_it_off_or_are_inactive_get_no_push`:
            - a member with `notify_new_transactions => false` and an inactive member (`is_active => false`) both get new items;
            - neither gets a push, and the admin still does.
        - `test_a_failing_push_is_logged_and_the_sync_still_succeeds`:
            - follow `BankNotificationsTest::test_failing_push_does_not_break_sync_and_still_marks_notified` for making the channel throw;
            - the command succeeds;
            - one `Log::warning('New transactions notification failed.', …)` carries only `user_id` and `error` (the exception's class basename).
        - `test_new_items_push_text_and_link`:
            - `(new NewTransactionsSynced(12))->toWebPush($user, …)->toArray()` has body `12 új tétel szinkronizálásra került`, title `Budget`, and `data.url` `/transactions?month=all`.

- [ ] **Step 2: Run them and see them fail**

Run: `docker compose exec app php artisan test --filter='push|new_items' tests/Feature/Banking/BankSyncTest.php`
Expected: FAIL, the class `NewTransactionsSynced` is missing.

- [ ] **Step 3: Implement.**
    - The migration, and the `User` fillable, cast and `@property`.
    - `NewTransactionsSynced`.
    - `NewTransactionsNotifier`:
        - for each user with `is_active` and `notify_new_transactions`, ordered by id, count `Transaction::query()->visibleTo($user)->where('id', '>', $afterId)`;
        - for a count of at least 1, `$user->notify(...)` inside `try`, with the `Log::warning` from Step 1 in `catch (Throwable)`.
    - `SyncBanksCommand`:
        - at the start, `$afterId = (int) Transaction::query()->max('id')`;
        - after the categorizer line, `$notified = $notifier->notify($afterId)` and `$this->info("{$notified} értesítés az új tételekről")`.

- [ ] **Step 4: Run them and see them pass**, plus the whole of `BankSyncTest` and `BankNotificationsTest`.

Run: `docker compose exec app php artisan test tests/Feature/Banking`
Expected: PASS. The existing `test_sync_command_categorizes_after_detecting_transfers` regex still matches, since it is multiline.

- [ ] **Step 5: Write the failing settings tests** in `NotificationSettingsTest`:
    - `test_settings_page_carries_the_new_items_switch`: a fresh user's page has `notifyNewTransactions === true` (`assertInertia`).
    - `test_user_turns_the_new_items_push_off_and_on`:
        - `PATCH route('notifications.update')` with `false` stores false and redirects back;
        - `true` stores true;
        - `'nope'` gives a `notify_new_transactions` error;
        - another user's flag never changes.

- [ ] **Step 6: Run them and see them fail**

Run: `docker compose exec app php artisan test tests/Feature/Settings/NotificationSettingsTest.php`
Expected: FAIL, the route is missing and the prop is absent.

- [ ] **Step 7: Implement.**
    - `NotificationController::edit(Request $request)` adds the prop.
    - `update(Request $request)` validates, saves, flashes the toast `{type: 'success', message: 'Mentve.'}` and returns `back()`.
    - The route goes in `routes/settings.php`, next to the others.

- [ ] **Step 8: Run them and see them pass**

Run: the Step 6 command. Expected: PASS.

- [ ] **Step 9: The page** (`settings/notifications.tsx`), below the device controls and shown on every device, push support or not:
    - a `Checkbox` with the `Label` „Szólj, ha új tételek érkeztek”;
    - the hint „A napi lekérések után, ha van új tételed. A fiókodra vonatkozik, minden eszközödön.”;
    - on change: `router.patch(update(), { notify_new_transactions: checked === true }, { preserveScroll: true })`.

- [ ] **Step 10: The checks** (all five). Expected: all green.

- [ ] **Step 11: Commit**

```bash
git add database/migrations/2026_12_31_000001_add_notify_new_transactions_to_users_table.php app/Notifications/NewTransactionsSynced.php app/Banking/NewTransactionsNotifier.php app/Models/User.php app/Console/Commands/SyncBanksCommand.php app/Http/Controllers/Settings/NotificationController.php routes/settings.php resources/js/pages/settings/notifications.tsx tests/Feature/Banking/BankSyncTest.php tests/Feature/Settings/NotificationSettingsTest.php
git commit -m "feat: push the count of new items after a sync, with a switch"
```

---

### Task 4: Go live

- [ ] **Step 1: README.** Add one line to the operations or features section: the new-items push, and where to switch it off. Commit `docs: new-items push in the README`.
- [ ] **Step 2: [deploy]** With the owner's OK in the conversation:
    - fast-forward `master` to `owner-wishes` and push;
    - run `systemctl start budget-update` on the server, or wait for the 5-minute timer.
- [ ] **Step 3: Verify on the server.**
    - `.deployed` holds the new HEAD.
    - The containers are healthy.
    - `migrate:status` shows `2026_12_31_000001` as Ran.
    - A count query shows `users.notify_new_transactions` true for every user.
- [ ] **Step 4: Owner check.**
    - In the rule form, „Egyezés: üres” works for the CIB loan with a narrow band.
    - The arrow appears on the Tételek list.
    - The toast no longer covers Mentés.
    - The next 06:00 or 18:00 sync with new items brings the push.
