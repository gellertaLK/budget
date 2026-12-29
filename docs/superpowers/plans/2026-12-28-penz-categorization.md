# Budget – Plan 2: Categorization

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every transaction gets a category and a „kire ment” (who it was for), mostly on its own. The admin manages the categories and ordered rules. Both users can categorize, split and annotate the items they see. The program learns from manual choices. The uncategorized items have their own list.

**Architecture:**

- **Order of automation** (spec, „Automatikus besorolás”): `TransferDetector` → rules → learning → uncategorized. One engine, `Categorizer`, does rules and learning. It runs after every sync, after every rule change, and after a manual edit (for the same counterparty only).
- **Never overwrite people:** automation only touches single-part transactions whose part is uncategorized or was set automatically (`rule`, `learned`). Manual parts and transfer legs stay as they are. A transfer found later overrides an automatic category.
- **Learning key:** `transactions.counterparty_key` is a normalized partner name („LIDL 0123 BUDAPEST” → `LIDL`), computed at ingest.
- **Member-safe handles:** transactions get a random `public_id` (UUID v4). Routes and props use it instead of the sequential id, so the member can edit without seeing id gaps left by hidden rows.
- **Visibility:** every read still goes through the `visibleTo(User)` scopes. Learning for an item only learns from parts its account owner may see. A hiding rule never touches the member's accounts.

**Tech Stack:** as in Plan 1: PHP 8.4, Laravel 13, Inertia 3, React 19, TypeScript, Tailwind 4, Wayfinder, Vite+, PostgreSQL 18, Docker Compose. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-21-penz-design.md` (Hungarian), with the 2026-12-28 owner decisions. Read it before any task. Plan 1's close-out, with its rulings and deferred minors, is `docs/superpowers/plans/2026-12-21-penz-foundation-and-bank-sync-closeout.md`.

**Scope:** plan 2 of the series. The spec's file import (older history from files) is not in this plan. It gets its own plan once the CIB route is known (owner decision 2026-12-28: no Revolut and UniCredit loaders; OTP decided when the member joins; CIB gives PDF statements for the last 6 months only). Plan 3 (thresholds, overview, charts, savings) is unchanged.

## Global Constraints

- **Name:** the app is „Budget”. Technical names use `budget` (repo `gellertaLK/budget`, `budget.gellerta.cc`, compose project `budget`, `/srv/budget`, artisan `budget:*`). The local folder stays `F:\myProjects\Penz`; spec and plan file names keep `penz`.
- **Paths and ports:**
    - The repo is `F:\myProjects\Penz`. `F:\myProjects\Activity` is read-only.
    - Every php/composer/artisan/npm command runs through Docker: `docker compose exec app <cmd>`.
    - Host ports: web 8081, Postgres 5434, Vite 5175.
- **Language and style:**
    - All UI text is Hungarian. Code identifiers, comments and commit messages are English.
    - Line endings are LF, files are UTF-8 (check new files with `file`). `composer lint` and `npm run check:fix` must leave the tree clean.
- **Branch:** work happens on branch `plan-2` (already created from `master` at `411588c`).
    - `master` changes only at the step marked **[deploy]**: merge `plan-2` into `master` and push.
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
    - On the production DB Claude runs only structure and count queries. Never select transaction contents, partner names or keys, unless the owner allows it for one specific case.
    - Log lines carry error codes and ids, never amounts, names, descriptions or counterparty keys.
- **Server:** SSH/scp only to `root@37.120.160.252` with `-i ~/.ssh/gellerta_vps`. No other host, ever. Secrets are never printed.
- **Money and dates:**
    - Money is stored as signed integers in minor units. Debit is negative. HUF displays as `241 300 Ft` (hu-HU, no decimals). Forint inputs accept a decimal comma.
    - Timestamps are UTC. Bank dates are `date` columns. "Today" uses `Europe/Budapest`.
- **Visibility:**
    - Every read that can reach a member goes through the `visibleTo(User $user)` scopes of `Transaction`, `TransactionPart`, `Account` and `BankConnection`. That covers lists, counts, sums, Inertia props, validation messages and redirects. No controller filters hidden data on its own.
    - Member props never carry a sequential transaction or part id. User ids and category ids are fine.
- **Who may do what** (spec, „Felhasználók és jogosultságok”):
    - Both users categorize, split and annotate any transaction they can see.
    - Only the admin manages categories and rules, hides, and uses „Mindig így”.
    - Admin pages live under the `admin` middleware. A member gets 403 there.
- **The checks:** every task ends with all of these, then a local commit:
    1. `docker compose exec app php artisan test` green;
    2. `docker compose exec app composer types:check` green;
    3. `docker compose exec app php artisan wayfinder:generate --with-form`, then `docker compose exec app npm run types:check` green;
    4. `docker compose exec app npm run check` green;
    5. `docker compose exec app npm run test:js` green.

## Review Focus

1. **A member edits an admin transaction that has hidden parts.** She sees only the visible parts and their sum. Expected: her split must add up to the visible sum, and the hidden parts stay untouched and hidden. No error message, prop or redirect reveals the full amount. Test: Task 4 `test_member_split_keeps_hidden_parts_and_validates_against_visible_sum`.
2. **Automation as a side channel.** A member's item must not learn a category from a part she cannot see. A hiding rule must not act on her accounts in any way, so its category does not show up there either. Tests: Task 3 `test_learning_ignores_parts_the_owner_cannot_see`, `test_hiding_rule_never_touches_member_accounts`.
3. **Automation overwriting people.** Re-running rules and learning never changes manual parts or transfer legs. A transfer pair found later wins over an automatic category. Deleting a rule never unhides anything. Tests: Task 3 `test_rerun_never_touches_manual_or_transfer_parts`, `test_transfer_detection_overrides_automatic_category`, `test_deleting_a_hiding_rule_keeps_items_hidden`.
4. **Messy partner data.** The name is missing, the description is multi-line with a bank's own label first, the text has accents, digits, a card-processor prefix or a city. Expected: a stable key, or none, never a key made of bank boilerplate. Test: Task 2 `CounterpartyKeyTest` data provider.
5. **Sequential ids in member props.** After this plan a member edits transactions. Expected: her props and the edit routes use only `public_id`, never `id`. Tests: Task 4 `test_member_props_and_routes_use_public_ids_only`; Plan 1's `test_member_props_never_contain_hidden_data` stays green.

---

### Task 1: Category management

**Files:**

- Create:
    - `app/Http/Controllers/Admin/CategoryController.php`
    - `app/Http/Requests/Admin/CategoryRequest.php`
    - `app/Support/CategoryTree.php`
    - `resources/js/pages/admin/categories/index.tsx`
    - `tests/Feature/Admin/CategoryAdminTest.php`
- Modify:
    - `routes/admin.php`
    - `resources/js/components/app-sidebar.tsx`: admin item „Kategóriák”

**Interfaces:**

- Consumes: `Category` (`parent_id`, `name`, `type`, `default_beneficiary`, `system_key`, `sort`), `CategoryType`, `DefaultBeneficiary`.
- Produces:
    - `CategoryTree::options(): list<array{id: int, name: string, type: string, children: list<array{id: int, name: string, type: string}>}>`: top-level categories by `sort`, each with its children by `sort`. Later tasks pass it as the `categories` prop to every page with a category picker.
    - Routes `admin.categories.index` (GET `admin/categories`), `admin.categories.store` (POST), `admin.categories.update` (PUT `admin/categories/{category}`), `admin.categories.destroy` (DELETE, body `move_to`: nullable category id), `admin.categories.move` (PATCH `admin/categories/{category}/move`, body `direction`: `up` or `down`).
    - On the index page every category row carries `parts_count`; Task 3 adds `rules_count`.

- [ ] **Step 1: Write the failing tests** in `CategoryAdminTest`:
    - `test_admin_sees_the_tree_and_member_gets_403`
    - `test_admin_creates_a_subcategory_that_inherits_the_parent_type`: POST name „Pékség”, parent Élelmiszer. The child's `type` is `expense`, whatever the request says.
    - `test_only_two_levels`: a parent that is itself a child → 422 on `parent_id`. A top-level category with children cannot get a parent → 422.
    - `test_expense_needs_a_default_beneficiary_and_others_have_none`: expense without `default_beneficiary` → 422. For `income`/`transfer`, the stored value is null.
    - `test_name_is_unique_among_siblings`: case-insensitive, after trimming.
    - `test_changing_a_parent_type_changes_its_children`.
    - `test_system_categories_keep_type_and_place_and_cannot_be_deleted`: `income` and `transfer` may be renamed. A type or parent change → 422. Delete → 422.
    - `test_a_category_with_children_cannot_be_deleted`: → 422 with message „Előbb az alkategóriáit helyezd át vagy töröld.”
    - `test_a_used_category_needs_a_target_to_be_deleted`: used by a part, no `move_to` → 422 on `move_to` with „Használatban van: válaszd ki, hová kerüljenek a tételei.” The category still exists. An unused one is deleted without `move_to`, toast „Kategória törölve.”
    - `test_delete_target_must_be_another_category_of_the_same_type`: the category itself, a missing id, or an income category for an expense one → 422 on `move_to` with „Ugyanilyen típusú, másik kategóriát válassz.” A child or a parent of the same type is accepted.
    - `test_deleting_moves_every_part_to_the_target`: a hidden part, a manual part with a beneficiary, and one part of a split transaction all move to the target. Their `is_hidden`, `beneficiary_user_id`, `categorized_by` and amounts are unchanged. The category is gone. Toast „Törölve, 3 tétel áthelyezve ide: {target name}.”
    - `test_move_swaps_sort_with_the_neighbour`: `up` on the first sibling changes nothing.
- [ ] **Step 2: Run them**, they fail (routes missing).
- [ ] **Step 3: Implement.**
    - Validation (`CategoryRequest`): `name` required, trimmed, at most 60 characters. `parent_id` nullable and must exist. `type` must be one of `CategoryType`, and is ignored for a child. `default_beneficiary` must be one of `DefaultBeneficiary`.
    - Delete: system categories and categories with children are refused first. A category is used when parts (and, from Task 3, rules) point to it; check with `exists()` queries, not a caught FK error. Moving and deleting happen in one `DB::transaction`, with the category row locked (`lockForUpdate`). The move is one `UPDATE` of `category_id`; nothing else on the parts changes.
    - The page is a mobile-first list. Each row shows the name, type and default („közös” / „aki fizette”), with up/down buttons. Children are indented under their parent. A `Dialog` holds the create/edit form. Delete is in that dialog, behind a confirm that says how many items use the category. When any do, the confirm asks „Hová kerüljenek a tételei?” with a select of the other categories of the same type, and its button reads „Áthelyezés és törlés”. The type select is hidden for children and for system categories.
- [ ] **Step 4: Run the tests**, green. Manual check at 360 px: no horizontal scrolling.
- [ ] **Step 5: Checks, commit** `feat: category management for the admin`.

---

### Task 2: Counterparty key

**Files:**

- Create:
    - `app/Categorization/TextFold.php`
    - `app/Categorization/CounterpartyKey.php`
    - `database/migrations/2026_12_30_000001_add_counterparty_key_to_transactions_table.php`
    - `tests/Unit/Categorization/CounterpartyKeyTest.php`
    - `tests/Unit/Categorization/TextFoldTest.php`
- Modify:
    - `app/Banking/TransactionIngestor.php`: sets `counterparty_key` on insert
    - `app/Models/Transaction.php`: fillable
    - `tests/Feature/Banking/` ingest test: asserts the key

**Interfaces:**

- Produces:
    - `TextFold::fold(?string $text): string`. ASCII transliteration (`Str::ascii`), upper case, every run of whitespace replaced by one space, trimmed. `null` gives `''`.
    - `CounterpartyKey::from(?string $name, ?string $description): ?string`, at most 60 characters.
    - Column `transactions.counterparty_key` (nullable string, indexed).

- [ ] **Step 1: Write the failing tests.**
    - `TextFoldTest`: `'  Árvíztűrő\n tükör '` → `'ARVIZTURO TUKOR'`; `null` → `''`.
    - `CounterpartyKeyTest`, a data provider of `[name, description, expected]`:
        - `['LIDL 0123 BUDAPEST', null, 'LIDL']`
        - `['Lidl', null, 'LIDL']`
        - `['SUMUP *KAVEZO 12', null, 'KAVEZO']`
        - `['PAYPAL *NETFLIX', null, 'NETFLIX']`
        - `['Spotify P1A2B3C4', null, 'SPOTIFY']`
        - `['TESCO-GLOBAL ÁRUHÁZAK ZRT.', null, 'TESCO GLOBAL ARUHAZAK']`
        - `['Kovács Anna', null, 'KOVACS ANNA']`
        - `[null, "Kártyás vásárlás\nLIDL 0123 BUDAPEST", 'LIDL']`
        - `[null, 'VÁSÁRLÁS 2026.07.01 POS', null]`
        - `['', '   ', null]`
        - `['12345678', null, null]`
- [ ] **Step 2: Run them**, they fail.
- [ ] **Step 3: Implement `CounterpartyKey::from`.**
    1. Candidates in order: the name, then each line of the description. The first one that yields a non-empty key wins, else `null`.
    2. For one candidate:
        - fold it;
        - drop a leading card-processor prefix up to and including `*` (`SUMUP *`, `SQ *`, `PAYPAL *`, `ZETTLE_*`, `IZ *`, and any `<WORD> *` / `<WORD>*` at the start);
        - turn every non-alphanumeric character into a space;
        - drop tokens that contain a digit, tokens of one letter, tokens in the place list and tokens in the boilerplate list;
        - keep the first 3 remaining tokens, joined by single spaces.
    3. The place list: `BUDAPEST BP HU HUN HUNGARY MAGYARORSZAG DEBRECEN SZEGED MISKOLC PECS GYOR`.
    4. The boilerplate list: legal forms `KFT ZRT NYRT BT KKT EV LTD GMBH INC LLC SRO`, and bank labels `VASARLAS KARTYAS KARTYA KARTYAVAL POS ATM ATUTALAS JOVAIRAS TERHELES BESZEDES DIJ KONYVELES ERTEKNAP KOZLEMENY`.
    5. Keep the lists as class constants, so a later look at real data can extend them in one place.
- [ ] **Step 4: Migration and ingest.**
    - The migration adds the column with an index. It backfills existing rows in chunks of 500 with `CounterpartyKey::from(counterparty_name, description)`, using the query builder, not models. `down()` drops the column.
    - `TransactionIngestor` fills it for each new row. Extend the existing ingest test: a fake bank item with name „LIDL 0123 BUDAPEST” is stored with key `LIDL`.
- [ ] **Step 5: Run the tests**, green. Checks, commit `feat: normalized counterparty key for learning and rules`.

---

### Task 3: Rules and the categorizer

**Files:**

- Create:
    - `app/Enums/RuleField.php`: `Counterparty = 'counterparty'`, `Description = 'description'`, `Any = 'any'`
    - `app/Enums/RuleOperator.php`: `Contains = 'contains'`, `Equals = 'equals'`
    - `app/Enums/Direction.php`: `Debit = 'debit'`, `Credit = 'credit'`
    - `app/Enums/RuleBeneficiary.php`: `Shared = 'shared'`, `Payer = 'payer'`, `User = 'user'`
    - `database/migrations/2026_12_30_000002_create_categorization_rules_table.php`
    - `app/Models/CategorizationRule.php`, `database/factories/CategorizationRuleFactory.php`
    - `app/Categorization/Categorizer.php`
    - `app/Console/Commands/CategorizeCommand.php` (`budget:categorize`)
    - `tests/Feature/Categorization/CategorizerTest.php`
- Modify:
    - `app/Banking/TransferDetector.php`: automatic parts count as unmarked
    - `app/Console/Commands/SyncBanksCommand.php`: runs the categorizer after the transfer detector
    - `app/Http/Controllers/Admin/CategoryController.php`: deleting moves rules with the parts

**Interfaces:**

- Consumes: `CounterpartyKey`, `TextFold`, `CategorizedBy` (`manual`, `rule`, `learned`, `transfer`), `DefaultBeneficiary`, `Transaction::visibleTo`, `TransactionPart::visibleTo`.
- Produces:
    - Table `categorization_rules`:
        - `id`, `sort` (int);
        - `field` (`RuleField`), `operator` (`RuleOperator`), `pattern` (string, at most 100);
        - `account_id` (nullable FK, cascade on delete), `direction` (nullable `Direction`);
        - `amount_min_huf_minor`, `amount_max_huf_minor` (nullable bigint, absolute values);
        - `category_id` (FK, restrict);
        - `beneficiary` (nullable `RuleBeneficiary`; null means the category's default), `beneficiary_user_id` (nullable FK users, set only for `user`);
        - `hides` (bool, default false), timestamps.
    - `CategorizationRule::matches(Transaction $transaction): bool`. It does not check `hides`; the categorizer does.
    - `Categorizer::run(?string $counterpartyKey = null): int`: the number of parts changed. `null` means every candidate.
    - `budget:categorize` prints `{n} tétel besorolva`.

**Candidates** are transactions with exactly one part, where that part's `categorized_by` is `null`, `rule` or `learned`. Nothing else is ever written.

**For each candidate, in order:**

1. **Rules by `sort`.** The first matching rule wins. It sets the category, the beneficiary and `categorized_by = rule`. If it `hides`, it also sets `is_hidden = true`. A rule never sets `is_hidden` to false.
    - A rule with `hides` is skipped (treated as not matching) for a transaction whose account owner is not an admin.
    - Matching folds both sides with `TextFold`. `counterparty` matches against the folded name, or the key when the name is empty. `description` matches against the folded description. `any` matches either.
    - `equals` compares whole strings, `contains` looks for a substring.
    - The account, direction (debit means `amount_minor < 0`) and the absolute `amount_huf_minor` band (inclusive) narrow the match.
2. **Learning, when no rule matches.** The source is the newest manual part with a category, on a single-part transaction with the same `counterparty_key`. Newest means the latest `booked_on`, then the highest id. The part must be visible to the candidate's account owner (`TransactionPart::visibleTo(owner)`). Learning copies the category and maps the beneficiary, sets `categorized_by = learned`, and never copies `is_hidden`. Build the source maps with one query per user, not one per transaction.
3. **Neither:** a part that was `rule` or `learned` goes back to uncategorized (`category_id` and `categorized_by` null). Its `is_hidden` is not touched.

**Beneficiary:**

- For income and transfer categories it is always null.
- From a rule: `shared` → null, `payer` → the account owner, `user` → `beneficiary_user_id`, null → the category default (`shared` → null, `payer` → the account owner).
- From learning: a shared source → null; a source whose beneficiary was its own account owner → the candidate's account owner; any other source → that same user.

- [ ] **Step 1: Write the failing tests** in `CategorizerTest`, using factories and invented partners:
    - `test_first_matching_rule_by_sort_wins`
    - `test_rule_conditions_account_direction_and_amount_band_narrow_the_match`
    - `test_matching_ignores_case_and_accents`: pattern „lidl” matches name „LIDL ÁRUHÁZ”.
    - `test_rule_beneficiary_defaults_and_payer_resolve_per_account_owner`
    - `test_learning_copies_category_and_maps_beneficiary_from_newest_manual_part`
    - `test_learning_ignores_parts_the_owner_cannot_see`: the admin's hidden manual „Ajándék” part on key `BOLT` does not teach the member's `BOLT` item. The admin's own new `BOLT` item does learn it.
    - `test_learning_ignores_split_transactions_as_sources`
    - `test_hiding_rule_hides_admin_items_and_never_touches_member_accounts`: the member's matching item stays uncategorized; it does not get the rule's category either.
    - `test_rerun_never_touches_manual_or_transfer_parts`
    - `test_automatic_part_without_a_match_goes_back_to_uncategorized`
    - `test_deleting_a_hiding_rule_keeps_items_hidden`: delete the rule, `run()`; the part has no category but is still hidden.
    - `test_run_scoped_to_a_counterparty_key_changes_only_that_key`
    - In `TransferDetectorTest`: `test_transfer_detection_overrides_automatic_category`. A leg categorized by a rule, whose peer arrives later, becomes a transfer pair.
    - In the sync command test: the output has a `{n} tétel besorolva` line after `{n} átvezetés`.
    - In `CategoryAdminTest`: `test_deleting_moves_rules_to_the_target_and_recategorizes`. The deleted category's default is „aki fizette”, the target's is „közös”. It has a rule with beneficiary null, a part that rule categorized, and a manual part paid for its account owner. After delete with `move_to`: the rule points to the target; the rule's part is in the target with beneficiary null; the manual part is in the target and keeps its beneficiary and `manual`. A category used only by a rule also needs `move_to`.
- [ ] **Step 2: Run them**, they fail.
- [ ] **Step 3: Implement** the enums, migration, model, factory and `Categorizer`.
    - Do the writes inside one `DB::transaction`, and only update parts whose values change.
    - `TransferDetector`: its candidate filter and `isUnmarked()` accept `categorized_by` in (`rule`, `learned`) as unmarked, alongside null. A detected transfer sets the category and `transfer`, and leaves `is_hidden` as it is.
    - `SyncBanksCommand` calls `Categorizer::run()` after the detector and prints the line.
    - `CategoryController::destroy`: a category used by a rule counts as used. Its rules are re-pointed to `move_to` in the same transaction as the parts, keeping their `sort`. After the commit it calls `Categorizer::run()`, so automatic parts follow the target's default beneficiary. The index rows get `rules_count`, and the delete confirm names both counts.
- [ ] **Step 4: Run the tests**, green. Checks, commit `feat: rules and learning categorize new transactions`.

---

### Task 4: Public ids and editing a transaction

**Files:**

- Create:
    - `database/migrations/2026_12_30_000003_add_public_id_to_transactions_table.php`
    - `app/Http/Controllers/TransactionPartsController.php`
    - `app/Http/Requests/TransactionPartsRequest.php`
    - `tests/Feature/Transactions/TransactionEditTest.php`
- Modify:
    - `routes/web.php`:
        - The `transaction` binding resolves by `public_id` through `visibleTo`.
        - Every `{transaction}` route uses `whereUuid('transaction')`, so a malformed value is a 404 before Postgres sees it.
        - New route `transactions.parts.update` (PUT `transactions/{transaction}/parts`). `transactions.hide` uses the `public_id` too.
    - `app/Models/Transaction.php`:
        - `getRouteKeyName()` returns `public_id`.
        - A `creating` hook sets `public_id = (string) Str::uuid()` when empty, so a model made through Eloquent has it in memory.
    - `app/Http/Controllers/TransactionController.php`: rows carry `public_id` for both users and no `id` for anyone
    - `resources/js/pages/transactions/index.tsx`: keys and the hide call use `public_id`
    - `tests/Feature/Transactions/TransactionListTest.php`

**Interfaces:**

- Produces:
    - Column `transactions.public_id`: uuid, not null, unique, DB default `gen_random_uuid()`. The default covers `insertOrIgnore` in the ingestor, which skips model events.
    - `PUT transactions/{public_id}/parts`, body:
        - `parts`: 1–10 items, each with `amount_huf_minor` (int), `category_id` (nullable int), `beneficiary_user_id` (nullable int; null = közös), `is_hidden` (bool, admin only);
        - `note`: nullable string, at most 500.
    - It redirects back with toast „Mentve.”

**Rules for the parts:**

- **Admin:** the parts replace every part of the transaction. Their sum must equal `amount_huf_minor`. `is_hidden` may be true only if the account belongs to the admin.
- **Member:** the parts replace only the visible parts. Their sum must equal the sum of the visible parts. The hidden parts stay as they are, and her `is_hidden` input is ignored.
- **Every part:** non-zero, with the same sign as the transaction.
- **Errors** name only the amount the user can see: „A részek összege {visible total} kell legyen.” for a mismatch, „A rész nem lehet nulla, és az előjele egyezzen a tételével.” for a sign or zero problem.
- **What gets stored:** a part with a category is stored as `manual`. A part without a category is stored uncategorized (`categorized_by` null). Categories must exist. Beneficiaries must be active users; for income and transfer categories the beneficiary is stored null.
- **After saving:** `Categorizer::run($transaction->counterparty_key)` runs when the key is not null, so the other items of that partner learn at once.

- [ ] **Step 1: Write the failing tests** in `TransactionEditTest`:
    - `test_admin_splits_a_transaction_into_two_manual_parts`
    - `test_parts_must_add_up_and_keep_the_sign`
    - `test_member_can_categorize_an_admin_item_she_sees`
    - `test_member_split_keeps_hidden_parts_and_validates_against_visible_sum`: the admin item is -10 000 Ft, with a hidden -3 000 Ft part. Her parts must add up to -7 000. A wrong sum gives an error text containing „7 000” and not „10 000”. Afterwards the hidden part is unchanged.
    - `test_member_cannot_hide_and_admin_cannot_hide_member_items`
    - `test_member_gets_404_for_hidden_or_delayed_items`: for an item she cannot see, the response is identical to that for a random uuid.
    - `test_manual_categorization_teaches_other_items_of_the_same_partner`
    - `test_member_props_and_routes_use_public_ids_only`: no `id` key in member rows; `route('transactions.parts.update', $transaction)` contains the uuid.
    - `test_malformed_public_id_is_404`: `123` and `not-a-uuid` give 404, not 500.
    - Update the Plan 1 list tests that read `id` from rows.
- [ ] **Step 2: Run them**, they fail.
- [ ] **Step 3: Implement** the migration (backfill comes from the column default), the model route key, the binding, the controller and the request. Do the parts replacement and the note in one `DB::transaction`.
- [ ] **Step 4: Run the tests**, green. Checks, commit `feat: both users can categorize and split what they see`.

---

### Task 5: Rule management and „Mindig így”

**Files:**

- Create:
    - `app/Http/Controllers/Admin/RuleController.php`
    - `app/Http/Requests/Admin/RuleRequest.php`
    - `resources/js/pages/admin/rules/index.tsx`, `resources/js/pages/admin/rules/form.tsx`
    - `tests/Feature/Admin/RuleAdminTest.php`
- Modify:
    - `routes/admin.php`
    - `resources/js/components/app-sidebar.tsx`: admin item „Szabályok”

**Interfaces:**

- Consumes: `CategorizationRule`, `Categorizer::run()`, `CategoryTree::options()`, `Transaction` by `public_id`.
- Produces routes:
    - `admin.rules.index`, `admin.rules.create` (GET, optional query `from={public_id}`), `admin.rules.store`;
    - `admin.rules.edit`, `admin.rules.update`, `admin.rules.destroy`;
    - `admin.rules.move` (PATCH, body `direction`: `up` or `down`).

- [ ] **Step 1: Write the failing tests** in `RuleAdminTest`:
    - `test_member_gets_403_on_every_rule_route`
    - `test_member_props_never_carry_rules`: no rule data in her shared props or her transaction page.
    - `test_store_validates`:
        - the pattern is required, trimmed, 1–100 characters;
        - the min is not above the max;
        - `beneficiary_user_id` is required only with `user`;
        - the account exists.
    - `test_saving_a_rule_recategorizes_and_reports_the_count`: toast „Szabály mentve, {n} tétel besorolva.”
    - `test_create_prefills_from_a_transaction`: `from={public_id}` gives field `counterparty`, operator `contains`, the pattern set to the counterparty key (or the folded name when the key is empty), and the category and beneficiary of its first part.
    - `test_move_and_destroy_rerun_the_categorizer`
- [ ] **Step 2: Run them**, they fail.
- [ ] **Step 3: Implement.**
    - **The list** is ordered, with up/down buttons. Each row reads as a sentence, e.g. „Ha a partner tartalmazza: „LIDL” → Élelmiszer, közös”. A hiding rule carries the label „elrejt”.
    - **The form:**
        - selects for the field („partner”, „közlemény”, „bármelyik”), the operator („tartalmazza”, „pontosan”), the account (optional; only the admin's and the member's visible accounts by name), the direction („mindegy”, „kiadás”, „bevétel”), the category and the beneficiary („a kategória alapértelmezése”, „közös”, „aki fizette”, or a user's name);
        - the pattern input;
        - min/max in forint;
        - the „Elrejtés” checkbox, with the hint „Csak a te számláid tételeire hat.”
    - Every store, update, move and destroy calls `Categorizer::run()`.
- [ ] **Step 4: Run the tests**, green. Manual check at 360 px. Checks, commit `feat: rule management with „Mindig így”`.

---

### Task 6: The transaction editor

**Files:**

- Create:
    - `resources/js/components/transaction-editor.tsx`
    - `resources/js/lib/parts.ts` (pure helpers)
    - `resources/js/lib/parts.test.ts`
- Modify:
    - `app/Http/Controllers/TransactionController.php`: richer rows and props
    - `resources/js/pages/transactions/index.tsx`
    - `tests/Feature/Transactions/TransactionListTest.php`

**Interfaces:**

- Consumes: `transactions.parts.update`, `CategoryTree::options()`, `admin.rules.create` with `from`.
- Produces row props: `public_id`, `booked_on`, `account_name`, `counterparty_name`, `description`, `note`, `amount_huf_minor` (the visible sum), `currency`, `amount_minor`, plus:
    - `parts`: list of `{amount_huf_minor, category_id, category_name, beneficiary_user_id, auto: bool}`; admin rows add `is_hidden` per part;
    - admin rows keep `is_hidden` and `hideable`.
    - `auto` is true for `rule` and `learned`. Members get only the visible parts (as now).
- Produces page props: `categories` (`CategoryTree::options()`) and `users` (`[{id, name}]`, active users).

**`parts.ts` helpers:**

- `parseForint(input: string): number | null`: `"1 234,5"` → `123450` (minor units), invalid → `null`.
- `formatForintInput(minor: number): string`
- `remainder(total: number, others: number[]): number`

- [ ] **Step 1: Write the failing tests.**
    - `parts.test.ts`: parsing with spaces, a decimal comma, a minus sign and junk; `remainder` with negatives.
    - `TransactionListTest`: rows carry `parts` with `auto`; `categories` and `users` are present; member rows have no `is_hidden` and no hidden part.
- [ ] **Step 2: Run them**, they fail.
- [ ] **Step 3: Implement.**
    - **The list:** tapping a row opens the editor in a `Sheet`, from the bottom on phones and from the right at `md` and wider.
        - The row shows each part's category, or „Besorolatlan” when it has none.
        - It shows a small „auto” badge when a part is automatic, and the beneficiary when it is not „közös”.
    - **The editor:**
        - **Header:** the date, partner, description and amount.
        - **Parts:**
            - Each part has the amount, a category select (grouped by parent; the parent itself is selectable), a beneficiary select („Közös” plus user names) and, for the admin on a `hideable` row, an „Elrejtve” checkbox.
            - The first part's amount is always the remainder and is read-only. „Rész hozzáadása” adds a part, and a remove button deletes any part except the first.
        - **Note:** a textarea for the note.
        - **Actions:** „Mentés”, and for the admin „Mindig így”, which opens `admin.rules.create?from={public_id}`.
        - Choosing a category fills the beneficiary from the category default (`shared` → Közös, `payer` → the account owner) until the user changes it by hand.
        - Validation errors from the server show under the parts.
    - Touch targets are at least 44 px. Inputs are at least 16 px, so iOS does not zoom.
- [ ] **Step 4: Run the tests**, green.
    - Manual check at 360×740 and on desktop: open, split in two, save, reopen. The parts persist and nothing scrolls sideways.
    - Delete any screenshots afterwards.
- [ ] **Step 5: Checks, commit** `feat: transaction editor with splitting and notes`.

---

### Task 7: Filters and the uncategorized list

**Files:**

- Modify:
    - `app/Http/Controllers/TransactionController.php`
    - `app/Http/Middleware/HandleInertiaRequests.php`: lazy shared prop `uncategorizedCount`
    - `resources/js/pages/transactions/index.tsx`
    - `resources/js/components/app-sidebar.tsx`: item „Besorolatlan” with the count badge, for both users
    - `tests/Feature/Transactions/TransactionListTest.php`

**Interfaces:**

- **Query parameters:**
    - `month`: `Y-m`, or `all` for every month;
    - `account`, as now;
    - `category`: a category id (a parent includes its children), or `none` for items with a visible uncategorized part;
    - `beneficiary`: `shared`, or a user id;
    - `hidden=1`: admin only, items with any hidden part or on a hidden account. A member's `hidden` is ignored.
- **Totals** follow the same filters.
- **`uncategorizedCount` (int):** the number of transactions visible to the user that have a visible part with no category, over all months. It is built through the `visibleTo` scopes.
- **The sidebar link** goes to `transactions.index` with `month=all&category=none`.

- [ ] **Step 1: Write the failing tests:**
    - `test_category_filter_includes_children`
    - `test_none_lists_only_items_with_an_uncategorized_visible_part`
    - `test_month_all_spans_every_month_and_totals_follow`
    - `test_beneficiary_filter`
    - `test_hidden_filter_is_admin_only`
    - `test_uncategorized_count_ignores_items_the_member_cannot_see`: the admin's hidden uncategorized item and a delayed one do not count for her.
    - Invalid filter values fall back to no filter. A `category` id that does not exist → no rows, not an error.
- [ ] **Step 2: Run them**, they fail.
- [ ] **Step 3: Implement.**
    - The filters sit in a collapsible row under the month and account selects. On phones they are stacked, and inputs are at least 16 px.
    - The month select gets „Összes hónap”.
    - The badge hides at 0.
- [ ] **Step 4: Run the tests**, green. Manual check at 360 px. Checks, commit `feat: filters and the uncategorized list`.

---

### Task 8: Go live

**Files:**

- Modify: `README.md`, a short „Besorolás” section:
    - the order of automation;
    - that `budget:categorize` re-runs it;
    - that a hiding rule only acts on the admin's own accounts.

- [ ] **Step 1: Final checks** on `plan-2`: all five checks green; `git status` clean.
- [ ] **Step 2: [deploy]** With the owner's OK in the conversation: fast-forward `master` to `plan-2` and push. Then:
    1. on the server, `systemctl start budget-update`;
    2. wait for `deployed <sha>`;
    3. check that the containers are healthy and no migration is pending.
- [ ] **Step 3: First run on production.** Run `budget:categorize` in the scheduler container (`< /dev/null`), then report counts only:
    - transactions per bank with `counterparty_key` null;
    - distinct keys per bank against transaction counts;
    - parts by `categorized_by`.
    - A high null share on one bank means its partner data needs a look. That look needs the owner's specific permission, because it would read content.
- [ ] **Step 4: Owner check on the phone:**
    1. categorize a few frequent partners by hand, and watch the other items of the same partner follow;
    2. create one rule with „Mindig így”;
    3. split one item;
    4. check that „Besorolatlan” counts down.

---

## Amendment 2026-12-29: the owner's decisions after the final review

The owner decided two open points (spec „Tanulás” and „Mit jelent a tagnak”). Tasks 9 and 10 run before Task 8's [deploy] step. The owner left „her transfer leg is labelled Átvezetés when its peer is hidden” and „the note is shared” as they are.

### Task 9: Visible items learn only from visible items

**Files:**

- Modify: `app/Categorization/Categorizer.php`
- Test: `tests/Feature/Categorization/CategorizerTest.php`

**Rule:**

- A candidate is **hidden** when its part `is_hidden` is true or its account `is_hidden` is true. A hidden candidate learns as today, from every manual choice its owner may see.
- A candidate that is **not hidden** learns only from sources whose part and account are both not hidden.
- Rules, the beneficiary mapping and everything else stay as they are. For the member nothing changes, because nothing she may see is hidden.
- Sources stay one query per owner and visibility class (`$sources[$ownerId][$hiddenClass]`).

- [ ] **Step 1: Write the failing test** `test_visible_items_learn_only_from_visible_sources`. The admin's manual BOLT sources are a visible one („Élelmiszer”, 2027-01-01) and a newer hidden part („Ajándék”, 2027-01-05). The admin's only KINCS source is on a hidden account („Ajándék”). Expected:
    - a visible admin BOLT item learns „Élelmiszer”;
    - a hidden-part admin BOLT item learns „Ajándék” and stays hidden;
    - an admin BOLT item on the hidden account learns „Ajándék”;
    - a visible admin KINCS item stays uncategorized.
- [ ] **Step 2: Update** `test_learning_ignores_parts_the_owner_cannot_see`: its admin item becomes a hidden-part item. It still learns „Ajándék” and stays hidden; the member items stay uncategorized.
- [ ] **Step 3: Run them**, the new test fails.
- [ ] **Step 4: Implement**, run green. Checks, commit `feat: visible items learn only from visible items`.

### Task 10: Public ids for accounts and bank connections

**Files:**

- Create:
    - `app/Models/Concerns/HasPublicId.php`: a trait with the `creating` hook (`public_id = (string) Str::uuid()` when empty) and `getRouteKeyName(): string` returning `public_id`. `Transaction` switches to it.
    - `database/migrations/2026_12_30_000004_add_public_id_to_accounts_and_bank_connections.php`: `public_id` uuid, not null, unique, DB default `gen_random_uuid()` on `accounts` and `bank_connections`, like Task 4.
- Modify:
    - `app/Models/Account.php`, `app/Models/BankConnection.php`: use the trait; document `public_id`.
    - `routes/web.php`: the `account` binding resolves by `public_id` through `Account::visibleTo`; `accounts.update` uses `whereUuid('account')`.
    - `app/Http/Controllers/TransactionController.php`:
        - the `?account=` filter takes a `public_id`. A value that is not a uuid, or names an account the user may not see, is a 404 (the same answer for both).
        - props: `accounts[]` is `{public_id, name, owner_name}`; the `accountId` prop becomes `account` (the `public_id` string or null).
    - `app/Http/Controllers/BankConnectionController.php`: `connections[]` and their `accounts[]` carry `public_id` and no `id`.
    - `app/Http/Middleware/HandleInertiaRequests.php`: `bankAlerts[].connectionId` becomes `connectionPublicId` (string).
    - `resources/js`: the transactions page filter, the banks page (keys, field ids, `update(account.public_id)`), the alert banner, `bank-alert-text.ts`, `types/global.d.ts`, and their tests.
    - Tests that pass `$account->id` as the `account` filter or read `id` from these props.
- **Stays as it is:** admin-only pages (categories, rules, users) keep their sequential ids, because only the admin sees them. The rule form's account list and `categorization_rules.account_id` stay internal ids. Logs, foreign keys and console output keep internal ids.

- [ ] **Step 1: Write the failing tests:**
    - `test_member_props_carry_no_sequential_account_or_connection_ids` (TransactionListTest): as the member, the `/transactions` and `/banks` props and the shared `bankAlerts` contain no `id`, `accountId` or `connectionId` key in any account, connection or alert. Every account and connection carries a uuid `public_id`.
    - `test_account_filter_takes_a_public_id` (TransactionListTest, replacing the numeric cases): filtering by a `public_id` works; the numeric id, `abc` and a random uuid are 404; for the member, a hidden account's `public_id` is 404 and for the admin it is 200.
    - `test_account_update_uses_the_public_id` (BankLinkTest): the owner updates by `public_id`; the numeric id is 404; the member gets 404 for a hidden admin account's `public_id`.
- [ ] **Step 2: Run them**, they fail.
- [ ] **Step 3: Implement.** Plan 1's `test_member_props_never_contain_hidden_data` and Task 4's public-id tests stay green.
- [ ] **Step 4: Run the tests**, green. Manual check at 360 px: the account filter and the banks page work. Checks, commit `feat: accounts and bank connections use random public ids`.
