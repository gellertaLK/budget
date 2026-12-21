# Budget – Plan 1: Foundation and Bank Sync

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Budget runs live at `budget.gellerta.cc` behind Cloudflare Access, with working push notifications on both phones. All five bank accounts are linked through Enable Banking and synced twice a day. Own-account transfers are recognised. Both users see a transaction list that honours hiding and the 24-hour delay. Bank consent and sync problems raise notifications.

**Architecture:** This is a new Laravel app in its own repo. It is bootstrapped from the Activity repo's foundation: Docker dev setup, username login, Hungarian locale, user admin and the deploy scripts. The game code is stripped out.

- **Bank data:** an `EnableBankingClient` (RS256 JWT) feeds a `TransactionIngestor`. The ingestor writes `transactions` and their `transaction_parts`.
- **Visibility:** what a member may see is decided in one place, the `visibleTo(User)` query scopes.
- **Scheduled work:** a `scheduler` container (`schedule:work`) runs the sync, the transfer detection and the consent reminders.
- **Notifications:** Web Push via `laravel-notification-channels/webpush`, with a push-only service worker.

**Tech Stack:** PHP 8.4, Laravel 13 (≥ 13.13), Fortify, Inertia 3, React 19, TypeScript, Tailwind 4, Wayfinder, Vite+ (`vp`, Vitest), PostgreSQL 18, Docker Compose, `firebase/php-jwt`, `laravel-notification-channels/webpush` ^13, Cloudflare Tunnel + Access, Enable Banking API, MNB SOAP rates.

**Spec:** `docs/superpowers/specs/2026-12-21-penz-design.md` (Hungarian). Read it before any task.

**Scope:** This is plan 1 of 3.

- **Plan 2 (Múlt és besorolás):** export masking, file import with the four bank parsers, category admin, rules, learning, editing and splitting, the uncategorized list.
- **Plan 3 (Elemzés):** thresholds and their alerts, the overview, charts, the savings page.

This plan already creates the tables those plans build on (`categories`, `transaction_parts` with `beneficiary_user_id`, `categorized_by`, `is_hidden`).

## Global Constraints

- **Name:** the app is „Budget” (owner decision 2026-12-21, replacing „Pénz”). Technical names use `budget`: repo `gellertaLK/budget`, `budget.gellerta.cc`, compose project `budget`, `/srv/budget`, artisan commands `budget:*`. The local folder stays `F:\myProjects\Penz`, and the spec and plan file names keep `penz`.
- **Paths and ports:**
    - The repo is `F:\myProjects\Penz` (its own git repo).
    - The reference repo `F:\myProjects\Activity` is read-only for this plan. Never modify it.
    - Every php/composer/artisan/npm command runs through Docker: `docker compose exec app <cmd>`.
    - Host ports: web 8081, Postgres 5434, Vite 5175. Activity uses 8080/5433/5174, and 5173 is taken.
- **Language and style:**
    - All UI text is Hungarian. Code identifiers, comments and commit messages are English.
    - Line endings are LF. `composer lint` and `npm run check:fix` must leave the tree clean.
- **Branch:** work happens on branch `plan-1`.
    - `master` changes only at steps marked **[deploy]**: merge `plan-1` into `master` and push.
    - From Task 2 on, a push to `master` is a production deploy. Every [deploy] step needs the owner's OK in the conversation first.
- **Commits:**
    - Never push outside [deploy] steps.
    - Trailer: `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
    - Repo-local git identity `gellerta <g3ll3rt@gmail.com>` (already set).
- **Tests:**
    - They run on Postgres database `budget_testing`, never SQLite.
    - Outside HTTP is always faked (`Http::fake`, `Notification::fake`).
- **Real bank data:**
    - It never enters the repo, tests, fixtures, logs or Claude's context.
    - On the production DB Claude runs only structure and count queries (e.g. `count(*)`, `min/max(booked_on)` per account). Never select transaction contents unless the owner allows it for one specific case.
    - Log lines carry error codes and ids, never amounts, names or descriptions.
- **Server:**
    - SSH/scp only to `root@37.120.160.252` with `-i ~/.ssh/gellerta_vps`. No other host, ever.
    - Secrets (APP_KEY, DB password, VAPID private key, Enable Banking key) are never printed or pasted. They go into files on the server through pipes.
    - Secret files are mode 600. The Enable Banking key is the exception: 640 `root:33`, so www-data in the containers can read it.
- **Money and dates:**
    - Money is stored as signed integers in minor units (fillér/cents). Debit is negative. HUF is formatted for display as `241 300 Ft` (hu-HU, no decimals).
    - Timestamps are stored in UTC (the app and DB stay UTC, as in Activity).
    - Bank dates are calendar dates (`date` columns). "Today" and all schedules use `Europe/Budapest`.
- **Visibility:**
    - Every read that can reach a member (non-admin) goes through the `visibleTo(User $user)` scopes from Task 5.
    - That includes lists, sums, Inertia props, notifications and banners. No controller filters hidden data on its own.
- **The checks:** every task ends with all of these, then a local commit:
    1. `docker compose exec app php artisan test` green;
    2. `docker compose exec app composer types:check` green;
    3. `docker compose exec app php artisan wayfinder:generate --with-form`, then `docker compose exec app npm run types:check` green;
    4. `docker compose exec app npm run check` green;
    5. `docker compose exec app npm run test:js` green.

## Review Focus

1. **A hidden item reaching the member through a side path.** Side paths are a sum, a count, an Inertia prop, an original-currency amount, a transfer leg, a bank banner or a notification. A reasonable admin expects the member's view to look as if the item never existed. Tests: Task 5 visibility matrix; Task 10 `test_leg_paired_with_hidden_account_is_hidden_too`; Task 12 `test_member_props_never_contain_hidden_data`.
2. **Overlapping sync windows and identical purchases.** Each sync re-reads 7 days. Two same-price coffees at the same place on the same day have no `entry_reference`. Expected: no duplicates, and no lost second coffee. Test: Task 9 `test_identical_unreferenced_items_survive_resync`.
3. **Re-linking a bank after consent expiry.** The new session brings new account `uid`s. Expected: the same `accounts` rows are reused (matched by `identification_hash`), with their history, names and hidden flags. Test: Task 7 `test_relink_reuses_accounts_and_resets_connection`.
4. **One broken connection during a sync run.** Expected: the other connections still sync. The failure is counted, and it is reported exactly once at the third consecutive failure. Tests: Task 9 `test_failing_connection_does_not_stop_others`; Task 11 `test_sync_failure_notifies_once_at_third_failure`.
5. **The 24-hour delay boundary.** An admin-account item must not be visible to the member one second before `imported_at + 24h`. If the admin hides it inside the window, the member never sees it. Test: Task 5 `test_member_sees_admin_item_only_after_24_hours`.

---

### Task 1: Bootstrap the repo from Activity's foundation

**Files:**

- Copy: the tree of `F:\myProjects\Activity` at `master`, via `git -C ../Activity archive master | tar -x -C .`, run in `F:\myProjects\Penz`.
- Delete (game, words, phone mode, Activity docs, deploy, CI):
    - `app/Enums/{Deck,SoundVariant,WordType}.php`, `app/Game/`, `app/Policies/GameSessionPolicy.php`
    - `app/Http/Controllers/{GameController,Admin/SettingsController,Admin/WordController}.php`
    - `app/Http/Requests/{Admin/SettingsRequest,Admin/WordRequest}.php`, `app/Http/Requests/Game/`
    - `app/Models/{GameSession,GameSessionWord,GameSettings,Word}.php`
    - `database/data/`, `database/factories/WordFactory.php`, `database/migrations/2026_12_17_*`, `database/seeders/WordSeeder.php`
    - `resources/js/components/game/`, `resources/js/components/{word-text-field,word-type-badge}.tsx`
    - `resources/js/hooks/use-wake-lock.ts`, `resources/js/layouts/game-layout.tsx`
    - `resources/js/lib/game/`, `resources/js/lib/{word-list,word-list.test,words}.ts`
    - `resources/js/pages/admin/settings.tsx`, `resources/js/pages/admin/words/`, `resources/js/pages/game/`
    - `tests/Feature/Admin/{SettingsAdminTest,WordAdminTest}.php`, `tests/Feature/Game/`, `tests/Feature/Seeders/`
    - `tests/Unit/{WordCsvIntegrityTest,WordTest}.php`
    - `docs/superpowers/plans/2026-12-17-activity-v1.md`, `docs/superpowers/plans/2026-12-21-own-server.md`, `docs/superpowers/specs/2026-12-17-activity-v1-design.md`, `docs/superpowers/specs/2026-12-21-own-server-design.md`
    - `deploy/` (Task 2 recreates its own), `docker-compose.phone.yml`, `scripts/{phone,dev}.ps1`, `.github/`
- Modify:
    - `docker-compose.yml`: `name: budget`, image `budget-php:dev`, web `${APP_PORT:-8081}:80`, vite `5175:5175`, Postgres `127.0.0.1:${DB_FORWARD_PORT:-5434}:5432`, DB defaults `budget`. Remove the `tunnel` and `tunnel-named` services.
    - `docker/postgres/init/01-testing-db.sql`: `CREATE DATABASE budget_testing;`.
    - `phpunit.xml`: `DB_DATABASE=budget_testing`.
    - `vite.config.ts`: `server.port: 5175`, plus the matching hmr port if set.
    - `.env.example`: `APP_NAME=Budget`, `APP_URL=http://localhost:8081`, `APP_PORT=8081`, `DB_DATABASE/DB_USERNAME=budget`, `DB_FORWARD_PORT=5434`. Delete the `CLOUDFLARE_TUNNEL_TOKEN`, `PHONE_URL`, `VPS_TUNNEL_TOKEN` and `R2_*` lines.
    - `routes/web.php`: inside `auth`, only `Route::inertia('/', 'home')->name('home')`.
    - `routes/admin.php`: only the `users.*` routes.
    - `resources/js/pages/home.tsx` (create): heading „Budget”, text „Itt lesz az áttekintés.”.
    - Navigation (`resources/js/components/app-sidebar.tsx` / `app-header.tsx`, whichever Activity uses): entries „Kezdőlap” (`home`) and, for admins, „Felhasználók” (`admin.users.index`). Remove the game, words and settings entries.
    - `scripts/db-backup.ps1`, `scripts/db-restore.ps1`: activity → budget.
    - `README.md`: rewrite as a short Hungarian dev guide. Cover what Budget is (one line, link to the spec), starting with `docker compose up -d`, the first-time setup commands, creating the admin with `app:create-admin`, the ports, and running the checks.
    - Any remaining `activity`/`Activity` string outside `vendor/` and `node_modules/`: `grep -rniI activity --exclude-dir={vendor,node_modules,.git} .` must print nothing.

**Interfaces:**

- Kept from Activity, and later tasks rely on them:
    - `User` with `username`, `is_admin`, `is_active`;
    - middleware alias `admin`;
    - command `app:create-admin`;
    - the admin user-management pages (`admin.users.*`);
    - the trusted-proxy setup;
    - the hu locale;
    - TS type `User`.
- Produces: route `home` and page `home`.

- [ ] **Step 1: Branch and copy.** `git switch -c plan-1`, then the archive copy above. `git status` shows the new files and leaves `docs/superpowers/specs/2026-12-21-penz-design.md` unchanged.
- [ ] **Step 2: Apply the deletions and modifications** from the Files list.
- [ ] **Step 3: First start.**
    1. `cp .env.example .env`.
    2. `docker compose up -d --build`, then `docker compose exec app composer install`, then `docker compose exec app php artisan key:generate`, then `docker compose exec app php artisan migrate`.
    3. Expected: `docker compose exec postgres psql -U budget -l` lists `budget` and `budget_testing`.
- [ ] **Step 4: Fix what the deletions broke.** Run the checks. Fix leftover imports and references, e.g. in `HandleInertiaRequests`, `app.tsx` layout cases, `lang/hu.json` keys (keys may stay), and the tests asserting the game home. `tests/Feature/Auth/AuthenticationTest` still expects a redirect to `home`.
      Expected: all checks green.
- [ ] **Step 5: Manual check.**
    1. `docker compose exec app php artisan app:create-admin --name=Fejlesztő --username=dev` (prompts for the password).
    2. Open http://localhost:8081: the login page appears. After login, „Budget – Itt lesz az áttekintés.” shows, and „Felhasználók” is in the nav.
- [ ] **Step 6: Commit** `chore: bootstrap Budget from the Activity foundation`.

---

### Task 2: Production deploy at budget.gellerta.cc behind Cloudflare Access

**Files:**

- Create `deploy/budget/` from Activity's `deploy/activity/` with `activity` → `budget` (read them in `F:\myProjects\Activity\deploy\activity\`):
    - `Dockerfile` (`VITE_APP_NAME=Budget`), `entrypoint.sh` (installed as `budget-entrypoint`), `php.ini`, `nginx.conf` (keeps the `X-Forwarded-Proto: http` → 301 https redirect);
    - `env.example`: `APP_NAME=Budget`, `APP_URL=https://budget.gellerta.cc`, DB/POSTGRES `budget`, `SESSION_SECURE_COOKIE=true`, `QUEUE_CONNECTION=sync`;
    - `compose.yml`: `name: budget`; images `budget-app:prod`/`budget-web:prod`; edge alias `budget-web`; the same healthchecks. Add a `scheduler` service:

```yaml
scheduler:
    image: budget-app:prod
    restart: unless-stopped
    env_file: ../../.env
    user: www-data
    command: ['php', 'artisan', 'schedule:work']
    depends_on:
        app:
            condition: service_healthy
```

- Create `deploy/server/` from Activity's `deploy/server/` (without `bootstrap.sh`; the server is already bootstrapped):
    - `update.sh`: `/srv/budget`, `deploy/budget/compose.yml`, lock `/run/budget-deploy.lock`.
    - `backup.sh`: `/srv/backups/budget`, R2 key prefix `budget/`, the same `/etc/gellerta/backup.env` and `backup-recipient.txt`.
    - `refresh.sh`: budget only. No edge part; Activity's refresh already handles edge.
    - `systemd/budget-update.{service,timer}` (every 5 min), `budget-backup.{service,timer}` (03:30), `budget-refresh.{service,timer}` (Sun 04:15).
- Modify `.gitignore`: add `/.deployed`, `/.attempted`.
- Modify `README.md`: add an „Éles szerver (budget.gellerta.cc)” section, modelled on Activity's: update, backups, restore, secrets, useful commands, and the Access setup from Step 3.

**Interfaces:**

- Produces:
    - compose services `app`, `web` (edge alias `budget-web`), `scheduler`, `postgres`;
    - server paths `/srv/budget`, `/srv/backups/budget/{nightly,pre-deploy}`;
    - units `budget-update`, `budget-backup`, `budget-refresh`.

- [ ] **Step 1: Validate locally.**
    - `docker compose -f deploy/budget/compose.yml config -q`: exit 0. The `edge` network may need to exist: `docker network create edge` locally, removed afterwards.
    - `shellcheck deploy/server/*.sh`: run through `docker run --rm -v "$PWD:/mnt" koalaman/shellcheck:stable`. Expected: clean.
    - Then commit `feat(deploy): production image, compose and server scripts`.
- [x] **Step 2: Owner steps (GitHub).** DONE before execution (2026-12-21): the empty private repo `gellertaLK/budget` exists. The deploy key from Step 4.2 is handed to the owner; confirm with them that it is added before Step 4.3.
- [x] **Step 3: Owner steps (Cloudflare).** DONE before execution (2026-12-21) and verified: `/` → 302 to `restless-wave-f368.cloudflareaccess.com`, `/manifest.webmanifest` → 502 without Access (origin not running yet), `http://` → 301 https. What the owner set up:
    1. Tunnel `gellerta-vps` → Public hostname `budget.gellerta.cc` → `http://budget-web:80`.
    2. Zero Trust → Access → Applications → Self-hosted `budget.gellerta.cc`:
        - policy „Allow” for the two e-mail addresses, the owner's and the wife's (the owner types them in the dashboard; they never go into the repo);
        - session duration 30 days;
        - login method: one-time PIN.
- [ ] **Step 4: Server.** This step uses only the allowed SSH target.
    1. `install -d -m 700 /srv/backups/budget/nightly /srv/backups/budget/pre-deploy`.
    2. DONE before execution: the deploy key `/root/.ssh/github_budget` and the `Host github-budget` block (HostName github.com, IdentityFile `/root/.ssh/github_budget`, IdentitiesOnly yes) exist on the server. Do not recreate them.
    3. After the owner has added the key: `git clone git@github-budget:gellertaLK/budget.git /srv/budget`.
    4. Write `/srv/budget/.env` from `deploy/budget/env.example` (mode 600):
        - `APP_KEY=base64:$(openssl rand -base64 32)`;
        - DB and POSTGRES password `$(openssl rand -hex 24)`.
    5. Install the systemd units and `systemctl enable --now budget-update.timer budget-backup.timer budget-refresh.timer`.
- [ ] **Step 5: [deploy]** After the owner's OK:
    1. `git switch master && git merge --ff-only plan-1`;
    2. `git remote add origin https://github.com/gellertaLK/budget.git && git push -u origin master` (HTTPS, like Activity's remote; the local machine has no GitHub SSH setup);
    3. `git switch plan-1`.
    4. On the server: `systemctl start budget-update`, then `journalctl -u budget-update -n 50`.
       Expected: `deployed <sha>`; `docker compose -f deploy/budget/compose.yml ps` shows app and web healthy, scheduler running.
- [ ] **Step 6: Verify.**
    - `curl -sI http://budget.gellerta.cc/login` → 301 to https.
    - `curl -sI https://budget.gellerta.cc/login` → 302 to `*.cloudflareaccess.com` (Access active).
    - The owner creates the admin in their own terminal (the password prompt is theirs): `ssh -t -i ~/.ssh/gellerta_vps root@37.120.160.252 'cd /srv/budget && docker compose -f deploy/budget/compose.yml exec app php artisan app:create-admin --name=<név> --username=<név>'`.
    - The owner logs in on the phone: Access PIN, then the app login. „Budget – Itt lesz az áttekintés.” shows.
    - The owner creates the wife's user (not admin) under „Felhasználók”.
- [ ] **Step 7: Backup check.** `systemctl start budget-backup`, then `rclone lsf "r2:${R2_BUCKET}/budget/"` (with `/etc/gellerta/backup.env` sourced) lists one `*.dump.age`.

---

### Task 3: Installable app, Web Push, and the Access test on real devices

Spec: „Access és a telepített app”. This task is the gate the spec puts first.

**Files:**

- `composer require firebase/php-jwt laravel-notification-channels/webpush:^13.0`. JWT is used in Task 6; installing it now saves one image rebuild. Publish the webpush migration and config.
- Modify `app/Models/User.php`: `use HasPushSubscriptions`.
- Modify `.env.example` and `deploy/budget/env.example`: `VAPID_PUBLIC_KEY=`, `VAPID_PRIVATE_KEY=`, `VAPID_SUBJECT=https://budget.gellerta.cc`.
- Create `app/Notifications/TestPush.php`: channel `WebPushChannel`, title „Budget”, body „Teszt értesítés – működik.”, data `url: '/'`.
- Create `app/Http/Controllers/Settings/NotificationController.php`:
    - `edit()` renders `settings/notifications`;
    - `subscribe(PushSubscriptionRequest)` calls `$user->updatePushSubscription($endpoint, $p256dh, $auth, $contentEncoding)`;
    - `unsubscribe(Request)` calls `deletePushSubscription($endpoint)`;
    - `test()` notifies the user with `TestPush`, then redirects back with flash „Teszt értesítés elküldve.”.
- Create `app/Http/Requests/Settings/PushSubscriptionRequest.php`: `endpoint` required url max:500; `keys.p256dh` and `keys.auth` required string; `content_encoding` nullable in `aesgcm,aes128gcm`.
- Modify `routes/settings.php`:
    - `GET settings/notifications` → `notifications.edit`;
    - `POST settings/notifications/subscription` → `push-subscriptions.store`;
    - `DELETE settings/notifications/subscription` → `push-subscriptions.destroy`;
    - `POST settings/notifications/test` → `push-test`.
- Modify `HandleInertiaRequests::share`: `vapidPublicKey => config('webpush.vapid.public_key')`.
- Create `public/sw.js`: `push` event → `showNotification(title, { body, icon: '/icon-192.png', data: { url } })`; `notificationclick` → focus an open client or `clients.openWindow(url)`. **No `fetch` listener**, with a comment explaining why (it would swallow the Access login redirect).
- Replace the PWA assets:
    - `public/manifest.webmanifest`: `name`/`short_name` „Budget”, `start_url: "/"`, `display: "standalone"`, `theme_color` and `background_color` matching the app;
    - `public/{icon-192.png,icon-512.png,apple-touch-icon.png (180),favicon.svg,favicon.ico}`: a simple „Ft” mark, made from an SVG with any tool.
    - `resources/views/app.blade.php`: `<link rel="manifest" href="/manifest.webmanifest" crossorigin="use-credentials">`, apple-touch-icon, `apple-mobile-web-app-capable`.
- Create `resources/js/lib/push.ts`:
    - `urlBase64ToUint8Array(base64: string): Uint8Array`;
    - `pushSupport(env: { hasServiceWorker: boolean; hasPushManager: boolean; isIos: boolean; isStandalone: boolean }): 'supported' | 'needs-install' | 'unsupported'`;
    - `currentPushEnv(): PushEnv`, which reads `navigator`/`matchMedia('(display-mode: standalone)')`.
- Create `resources/js/lib/access-recovery.ts`: `shouldReloadAfterFailedVisit(state: { online: boolean; lastReloadAt: number | null; now: number }): boolean`. It returns true when online and no reload has happened in the last 60 s.
    - Wire it in `app.tsx` to the Inertia router's network-failure event (check the Inertia 3 docs for the event name). Store `lastReloadAt` in `sessionStorage`; on true, call `window.location.reload()`.
    - Reason: when the Access session expires, a background visit gets a cross-origin redirect and fails. A full reload lets Access show its login page.
- Create `resources/js/pages/settings/notifications.tsx` („Értesítések”):
    - shows the support state;
    - for `needs-install`: „iPhone-on előbb add hozzá a kezdőképernyőhöz: Megosztás → Főképernyőhöz adás, majd onnan nyisd meg.”;
    - buttons „Bekapcsolás ezen az eszközön” (registers `/sw.js`, asks permission, subscribes with the VAPID key, posts to `push-subscriptions.store`), „Kikapcsolás” and „Teszt értesítés”.
    - Add „Értesítések” to the settings nav.
- Tests:
    - create `tests/Feature/Settings/NotificationSettingsTest.php`;
    - create `resources/js/lib/push.test.ts`, `resources/js/lib/access-recovery.test.ts`.

**Interfaces:**

- Produces:
    - `User::notify()` over `WebPushChannel` (later notifications use `via() => [WebPushChannel::class]`);
    - route names `notifications.edit`, `push-subscriptions.store`, `push-subscriptions.destroy`, `push-test`;
    - shared prop `vapidPublicKey`;
    - `public/sw.js` handles payloads `{ title, body, data: { url } }`.

- [ ] **Step 1: Write the failing tests.**

```php
// NotificationSettingsTest
public function test_user_can_store_and_delete_a_push_subscription(): void
{
    $user = User::factory()->create();
    $payload = ['endpoint' => 'https://push.example.test/abc', 'keys' => ['p256dh' => 'key', 'auth' => 'secret'], 'content_encoding' => 'aes128gcm'];
    $this->actingAs($user)->post(route('push-subscriptions.store'), $payload)->assertRedirect();
    $this->assertSame(1, $user->pushSubscriptions()->count());
    $this->actingAs($user)->delete(route('push-subscriptions.destroy'), ['endpoint' => $payload['endpoint']])->assertRedirect();
    $this->assertSame(0, $user->pushSubscriptions()->count());
}
public function test_test_push_is_sent_to_the_current_user_only(): void
{
    Notification::fake();
    [$me, $other] = User::factory()->count(2)->create();
    $this->actingAs($me)->post(route('push-test'))->assertRedirect();
    Notification::assertSentTo($me, TestPush::class);
    Notification::assertNotSentTo($other, TestPush::class);
}
public function test_subscription_requires_valid_endpoint_and_keys(): void   // missing keys.auth → 302 back with errors, nothing stored
public function test_settings_page_shares_the_vapid_public_key(): void      // config(['webpush.vapid.public_key' => 'PUB']); page prop vapidPublicKey === 'PUB'
```

```ts
// push.test.ts
expect(Array.from(urlBase64ToUint8Array('AQID'))).toEqual([1, 2, 3]);
expect(Array.from(urlBase64ToUint8Array('-_8'))).toEqual([251, 255]);
expect(
    pushSupport({
        hasServiceWorker: true,
        hasPushManager: true,
        isIos: false,
        isStandalone: false,
    }),
).toBe('supported');
expect(
    pushSupport({
        hasServiceWorker: true,
        hasPushManager: false,
        isIos: true,
        isStandalone: false,
    }),
).toBe('needs-install');
expect(
    pushSupport({
        hasServiceWorker: true,
        hasPushManager: true,
        isIos: true,
        isStandalone: true,
    }),
).toBe('supported');
expect(
    pushSupport({
        hasServiceWorker: false,
        hasPushManager: false,
        isIos: false,
        isStandalone: false,
    }),
).toBe('unsupported');
// access-recovery.test.ts
expect(
    shouldReloadAfterFailedVisit({
        online: true,
        lastReloadAt: null,
        now: 1000,
    }),
).toBe(true);
expect(
    shouldReloadAfterFailedVisit({
        online: false,
        lastReloadAt: null,
        now: 1000,
    }),
).toBe(false);
expect(
    shouldReloadAfterFailedVisit({
        online: true,
        lastReloadAt: 1000,
        now: 30_000,
    }),
).toBe(false);
expect(
    shouldReloadAfterFailedVisit({
        online: true,
        lastReloadAt: 1000,
        now: 62_000,
    }),
).toBe(true);
```

- [ ] **Step 2: Run them to verify they fail.**
    - `docker compose exec app php artisan test --filter=NotificationSettingsTest` → FAIL (no routes).
    - `docker compose exec app npm run test:js` → FAIL (no modules).
- [ ] **Step 3: Implement** the Files list. Dev VAPID keys: `docker compose exec app php artisan webpush:vapid`, which writes `.env`.
- [ ] **Step 4: Run the checks.** Expected: green. Commit `feat: installable app with web push and Access-safe reloads`.
- [ ] **Step 5: Server keys.**
    - On the server, generate the VAPID pair without printing it, e.g. `docker compose -f deploy/budget/compose.yml run --rm --no-deps app php artisan webpush:vapid --show`, piped straight into `/srv/budget/.env`. The builder picks the exact command; the private key is never shown.
    - Check that the `.env` has both keys: `grep -c '^VAPID_P' /srv/budget/.env` → 2.
- [x] **Step 6: Owner step (Cloudflare bypass).** DONE before execution (2026-12-21), with a simpler mechanism than separate Bypass apps: the main Access application's **Public path overrides** (Destinations → Manage public paths), which skip Access for these exact paths. Verified: `/manifest.webmanifest` reaches the origin without an Access redirect. The paths:
    - `budget.gellerta.cc/manifest.webmanifest`
    - `budget.gellerta.cc/apple-touch-icon.png`
    - `budget.gellerta.cc/icon-192.png`
    - `budget.gellerta.cc/icon-512.png`
    - `budget.gellerta.cc/favicon.ico`
    - `budget.gellerta.cc/favicon.svg`

    Everything else stays behind the main application. Record the same list, and the „Public path overrides” mechanism, in the README Access section. If a new public static file is ever needed, the owner adds its exact path there.

- [ ] **Step 7: [deploy]** After the owner's OK: merge `plan-1` → `master`, push, wait for `deployed <sha>`.
      Verify: `curl -s -o /dev/null -w '%{http_code}' https://budget.gellerta.cc/manifest.webmanifest` → 200; `/login` → 302 to Access.
- [ ] **Step 8: Device test with the owner.** Go through it step by step in the conversation, and record each result in the ledger.
    - **iPhone (owner):**
        1. In Safari, open `https://budget.gellerta.cc`, sign in to Access and then to the app.
        2. Add to Home Screen, then open the app from the icon. Is it full screen, and does sign-in work (Access + app)?
        3. Settings → Értesítések → Bekapcsolás, then „Teszt értesítés”. Does the notification arrive (also with the app closed)?
        4. Access expiry: the owner revokes their session in Zero Trust (My Team → Users → Revoke session) and reopens the app from the icon. Does the Access login page appear, and does the app work again after signing in?
    - **Pixel 8a (wife):** in Chrome, open the app, sign in, Bekapcsolás, „Teszt értesítés”. Does it arrive?
- [ ] **Step 9: Gate.**
    - **Every check passes:** ledger `Task 3: gate passed`. Skip Task 4.
    - **An iPhone check fails:** first try a fix inside this task's design: bypass paths, `crossorigin`, the reload handling. Re-deploy and re-test once.
    - **Still failing:** ledger `Task 3: gate failed — <which check, what happened>`, tell the owner, and do Task 4.

---

### Task 4 (only if the Task 3 gate failed): Replace Access with required two-factor login

Spec: „Ha ez nem megy: az Access lekerül…”.

**Files:**

- Restore Fortify 2FA from Activity's scaffold commit `e8690bc`. Read files with `git -C ../Activity show e8690bc:<path>`:
    - the two-factor migration columns;
    - `config/fortify.php` feature `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])`;
    - the `two-factor-challenge` page;
    - the manage-two-factor components;
    - `use-two-factor-auth.ts`;
    - `input-otp` (npm).
- Translate all restored UI text to Hungarian.
- Create `app/Http/Middleware/RequireTwoFactor.php`. An authenticated user without `two_factor_confirmed_at` is redirected to `security.edit` (where 2FA is set up), except on that page, the 2FA routes and logout. Append it to the `web` group.
- Tests: `tests/Feature/Auth/TwoFactorRequiredTest.php`:
    - `test_user_without_2fa_is_sent_to_setup`;
    - `test_user_with_2fa_must_pass_challenge`;
    - `test_setup_page_is_reachable_without_2fa`.

- [ ] **Step 1:** Write the three tests and watch them fail.
- [ ] **Step 2:** Implement, run the checks, then commit `feat: require two-factor login`.
- [ ] **Step 3:** **[deploy]** after the owner's OK. Then ask the owner to delete the Access applications for `budget.gellerta.cc`, the bypass ones too.
- [ ] **Step 4:** The owner and the wife set up 2FA. Repeat the Task 3 iPhone steps 2–3 and the Pixel test. Record the result in the ledger.

---

### Task 5: Data model and the visibility scopes

Spec: „Elrejtés”, „Tételek, kategóriák, »kire ment«”.

**Files:**

- Create `app/Enums/{CategoryType,DefaultBeneficiary,CategorizedBy,ConnectionStatus,TransactionSource}.php`, string-backed:
    - `CategoryType`: `expense|income|transfer`;
    - `DefaultBeneficiary`: `shared|payer`;
    - `CategorizedBy`: `manual|rule|learned|transfer`;
    - `ConnectionStatus`: `active|expired|revoked`;
    - `TransactionSource`: `bank|file`.
- Create migrations:
    - `bank_connections`: id, `user_id` FK, `aspsp_name`, `aspsp_country` char(2), `session_id` nullable, `valid_until` timestamptz nullable, `status` default `active`, `consecutive_failures` int default 0, `last_error` nullable string(64), `last_synced_at` timestamptz nullable, `reminded_10_at` and `reminded_3_at` timestamptz nullable, `expired_notified_at` timestamptz nullable, timestamps. Unique (`user_id`, `aspsp_name`, `aspsp_country`).
    - `accounts`: id, `user_id` FK (owner), `bank_connection_id` FK nullable (nullOnDelete), `identification_hash` unique nullable, `provider_uid` nullable, `iban` nullable, `name`, `currency` char(3), `is_tracked` bool default true, `is_hidden` bool default false, `last_synced_on` date nullable, `history_cutoff_on` date nullable, timestamps.
    - `categories`: id, `parent_id` FK nullable, `name`, `type`, `default_beneficiary` nullable, `system_key` unique nullable, `sort` int, timestamps.
    - `transactions`: id, `account_id` FK cascade, `booked_on` date, `amount_minor` bigint, `currency` char(3), `amount_huf_minor` bigint, `counterparty_name` nullable, `counterparty_iban` nullable, `description` text nullable, `merchant_category_code` nullable, `entry_reference` nullable, `dedup_key`, `source`, `imported_at` timestamptz, `visible_to_member_at` timestamptz, `note` text nullable, timestamps.
        - Unique (`account_id`, `dedup_key`). Index (`booked_on`), (`visible_to_member_at`).
    - `transaction_parts`: id, `transaction_id` FK cascade, `amount_huf_minor` bigint, `category_id` FK nullable, `beneficiary_user_id` FK nullable (null = közös), `categorized_by` nullable, `is_hidden` bool default false, `sort` int default 0, timestamps.
    - `exchange_rates`: id, `rate_on` date, `currency` char(3), `huf_per_unit` decimal(14,6), timestamps. Unique (`rate_on`, `currency`).
- Create models with factories:
    - `BankConnection`, `Account`, `Category`, `Transaction`, `TransactionPart`, `ExchangeRate`;
    - factory states `Account::hidden()`, `TransactionPart::hidden()`, `Transaction::forAccount()`.
- Create `database/seeders/CategorySeeder.php`, called from `DatabaseSeeder` and from a migration-safe command `budget:seed-categories`. The command is idempotent by name+parent and runs in the prod entrypoint after `migrate`. The list comes from the spec. Defaults: shared for Élelmiszer, Étterem…, Rezsi, Lakhatás, Háztartási cikk, Lakberendezés…, Autó, közlekedés, Gyerek, Utazás, Adósságrendezés; payer for Ruházat, Egészség…, Szórakozás…, Ajándék, Készpénzfelvétel, Egyéb. Subcategories inherit the parent's default.
    - Rezsi → Áram, Gáz, Víz, Közös költség, Internet és telefon;
    - Lakhatás → Lakáshitel, Lakásbiztosítás;
    - Autó, közlekedés → Üzemanyag, Szerviz, Biztosítás, Autópálya, Parkolás, Bérlet;
    - `Bevétel` (type income, `system_key` `income`);
    - `Átvezetés` (type transfer, `system_key` `transfer`).
- Modify `deploy/budget/entrypoint.sh`: after `migrate`, run `php artisan budget:seed-categories --no-interaction`.
- Visibility scopes:
    - **`Account::scopeVisibleTo(Builder $q, User $user)`:** an admin sees everything; a member sees `is_hidden = false`.
    - **`Transaction::scopeVisibleTo(Builder $q, User $user)`:** an admin sees everything. A member sees only transactions where:
        - `visible_to_member_at <= now()`;
        - the account is visible;
        - at least one part has `is_hidden = false`.
    - **`TransactionPart::scopeVisibleTo(Builder $q, User $user)`:** an admin sees everything; for a member, `is_hidden = false` and the parent transaction is visible.
    - **`Transaction::scopeWithVisibleAmount(Builder $q, User $user)`:** adds `visible_amount_huf_minor`, the sum of the visible parts.
- Static `Category::system(string $key): Category`: looks up by `system_key`, and fails if the row is missing.
- Constant `Transaction::MEMBER_DELAY_HOURS = 24`.
- Static `Transaction::memberVisibleAt(Account $account, CarbonImmutable $importedAt): CarbonImmutable`: `+24h` when `$account->user->is_admin`, else `$importedAt`.
- Test: `tests/Feature/Visibility/VisibilityTest.php`, `tests/Feature/Seeders/CategorySeederTest.php`.

**Interfaces:**

- Produces: everything listed above. Later tasks use exactly:
    - `Transaction::query()->visibleTo($user)`, `->withVisibleAmount($user)`;
    - `Account::query()->visibleTo($user)`;
    - `Transaction::memberVisibleAt($account, $importedAt)`;
    - `Category::system('transfer'|'income'): Category`.

- [ ] **Step 1: Write the failing tests.**

```php
// VisibilityTest (admin = User::factory()->admin(), member = User::factory())
public function test_member_sees_admin_item_only_after_24_hours(): void
{
    $this->travelTo('2027-01-10 06:00:00');
    $tx = $this->bankTx(owner: $this->admin, importedAt: now());       // helper: account + 1 part, visible_to_member_at via memberVisibleAt()
    $this->travelTo('2027-01-11 05:59:59');
    $this->assertFalse(Transaction::visibleTo($this->member)->whereKey($tx)->exists());
    $this->travelTo('2027-01-11 06:00:00');
    $this->assertTrue(Transaction::visibleTo($this->member)->whereKey($tx)->exists());
}
public function test_member_items_are_visible_to_everyone_immediately(): void      // owner member, importedAt now → visible to member and admin at once
public function test_admin_sees_everything(): void                                 // hidden part, hidden account, in-delay item: all visible to admin
public function test_hidden_account_hides_its_transactions_from_member(): void
public function test_fully_hidden_transaction_is_invisible_to_member(): void       // all parts hidden → not in visibleTo, not in TransactionPart::visibleTo
public function test_partly_hidden_transaction_shows_only_visible_sum(): void
{
    $tx = $this->bankTx(owner: $this->member, amountHufMinor: -2500000, parts: [[-1500000, false], [-1000000, true]]);
    $row = Transaction::visibleTo($this->member)->withVisibleAmount($this->member)->whereKey($tx)->first();
    $this->assertSame(-1500000, (int) $row->visible_amount_huf_minor);
    $this->assertSame(-2500000, (int) Transaction::withVisibleAmount($this->admin)->find($tx->id)->visible_amount_huf_minor);
}
public function test_hiding_inside_the_delay_window_means_member_never_sees_it(): void // hide at +1h, travel to +25h → still invisible
public function test_member_visible_at_rule(): void   // memberVisibleAt(admin account, t) == t+24h; memberVisibleAt(member account, t) == t

// CategorySeederTest
public function test_seeds_the_spec_categories_once(): void   // run twice → same count; 'Lakáshitel' parent 'Lakhatás'; Category::system('transfer')->type === CategoryType::Transfer; Élelmiszer default shared, Ruházat payer
```

- [ ] **Step 2: Run them to verify they fail.** `docker compose exec app php artisan test --filter='VisibilityTest|CategorySeederTest'` → FAIL (no tables).
- [ ] **Step 3: Implement** the Files list.
- [ ] **Step 4: Run the checks.** Expected: green. Commit `feat: accounts, transactions, parts, categories and visibility scopes`.

---

### Task 6: Enable Banking client

Spec: „Bankkapcsolat (Enable Banking)”. API base: `https://api.enablebanking.com`.

**Files:**

- Modify `config/services.php`:

```php
'enablebanking' => [
    'base_url' => env('ENABLE_BANKING_BASE_URL', 'https://api.enablebanking.com'),
    'app_id' => env('ENABLE_BANKING_APP_ID'),
    'key_path' => env('ENABLE_BANKING_KEY_PATH'),
],
```

- Add `ENABLE_BANKING_APP_ID=` and `ENABLE_BANKING_KEY_PATH=` to both env examples.
- Create `app/Banking/` with:
    - `EnableBankingClient`;
    - DTOs (readonly classes) `AspspData`, `SessionData`, `BankAccountData`, `BankTransactionData`;
    - `EnableBankingException`.
- Test: `tests/Unit/Banking/EnableBankingClientTest.php` (Http::fake). Generate a throwaway RSA key in `setUp` with `openssl_pkey_new` into `storage/framework/testing/eb-test.pem`.

**Interfaces:**

- Produces:

```php
final class EnableBankingClient {
    public function jwt(): string;                                    // RS256, header kid=app_id, claims iss=enablebanking.com, aud=api.enablebanking.com, iat=now, exp=now+3600
    /** @return list<AspspData> */ public function aspsps(string $country): array;   // GET /aspsps?country=..&psu_type=personal&service=AIS
    public function startAuthorization(AspspData $aspsp, CarbonImmutable $validUntil, string $state, string $redirectUrl): string;  // POST /auth → url
    public function createSession(string $code): SessionData;         // POST /sessions
    public function sessionStatus(string $sessionId): string;         // GET /sessions/{id} → status (AUTHORIZED, EXPIRED, ...)
    /** @return list<BankTransactionData> */
    public function bookedTransactions(string $accountUid, CarbonImmutable $from): array; // GET /accounts/{uid}/transactions?date_from=Y-m-d&transaction_status=BOOK, follows continuation_key until null
}
final readonly class AspspData { public function __construct(public string $name, public string $country, public int $maximumConsentValiditySeconds, public bool $beta) {} }
final readonly class SessionData { /** @param list<BankAccountData> $accounts */ public function __construct(public string $sessionId, public CarbonImmutable $validUntil, public array $accounts) {} }
final readonly class BankAccountData { public function __construct(public string $uid, public string $identificationHash, public ?string $iban, public ?string $name, public string $currency) {} }
final readonly class BankTransactionData {
    public function __construct(
        public ?string $entryReference, public string $amount /* "12.34", always positive */, public string $currency,
        public bool $isDebit, public ?string $bookingDate, public ?string $valueDate, public ?string $transactionDate,
        public ?string $counterpartyName, public ?string $counterpartyIban, public string $description, public ?string $merchantCategoryCode,
    ) {}
}
final class EnableBankingException extends RuntimeException {
    public function __construct(public readonly int $httpStatus, public readonly ?string $errorCode, string $message = '') {}
    public function isSessionGone(): bool;   // errorCode in EXPIRED_SESSION, CLOSED_SESSION, REVOKED_SESSION, SESSION_DOES_NOT_EXIST, WRONG_SESSION_STATUS
}
```

- Mapping rules:
    - **Debit or credit:** `isDebit` = `credit_debit_indicator === 'DBIT'`.
    - **Counterparty:** for a debit, the counterparty is `creditor.name` / `creditor_account.iban`; for a credit, it is `debtor.*`.
    - **Description:** `description` = `remittance_information` joined with a space (empty string if missing).
    - **Errors:** a non-2xx response throws `EnableBankingException(status, body.error ?? null)`. The exception message never contains the response body (it may hold bank data).

- [ ] **Step 1: Write the failing tests.**

```php
public function test_jwt_is_rs256_with_app_id_kid_and_fixed_claims(): void
{
    $this->travelTo('2027-01-10 12:00:00');
    [$header, $claims] = $this->decode($this->client()->jwt());   // firebase JWT::decode with the test public key
    $this->assertSame(['RS256', 'test-app-id'], [$header->alg, $header->kid]);
    $this->assertSame(['enablebanking.com', 'api.enablebanking.com'], [$claims->iss, $claims->aud]);
    $this->assertSame(3600, $claims->exp - $claims->iat);
}
public function test_booked_transactions_follow_continuation_and_map_fields(): void
{
    Http::fakeSequence('api.enablebanking.com/accounts/*')
        ->push(['transactions' => [[ 'entry_reference' => 'R1', 'transaction_amount' => ['currency' => 'HUF', 'amount' => '1234.50'], 'credit_debit_indicator' => 'DBIT', 'status' => 'BOOK', 'booking_date' => '2027-01-08', 'transaction_date' => '2027-01-07', 'creditor' => ['name' => 'Teszt Bolt'], 'remittance_information' => ['Vasarlas', 'Kartya'] ]], 'continuation_key' => 'K2'])
        ->push(['transactions' => [[ 'transaction_amount' => ['currency' => 'HUF', 'amount' => '500'], 'credit_debit_indicator' => 'CRDT', 'status' => 'BOOK', 'booking_date' => '2027-01-09', 'debtor' => ['name' => 'Valaki'], 'debtor_account' => ['iban' => 'HU00 1111'] ]], 'continuation_key' => null]);
    $items = $this->client()->bookedTransactions('uid-1', CarbonImmutable::parse('2027-01-01'));
    $this->assertCount(2, $items);
    $this->assertTrue($items[0]->isDebit);
    $this->assertSame(['1234.50', 'Teszt Bolt', 'Vasarlas Kartya', '2027-01-07'], [$items[0]->amount, $items[0]->counterpartyName, $items[0]->description, $items[0]->transactionDate]);
    $this->assertSame(['Valaki', 'HU00 1111', null], [$items[1]->counterpartyName, $items[1]->counterpartyIban, $items[1]->entryReference]);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'date_from=2027-01-01') && str_contains($r->url(), 'transaction_status=BOOK'));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'continuation_key=K2'));
}
public function test_create_session_maps_accounts(): void            // uid, identification_hash, account_id.iban, name, currency, access.valid_until
public function test_start_authorization_posts_access_aspsp_state_redirect(): void  // body access.valid_until RFC3339, aspsp{name,country}, state, redirect_url, psu_type=personal → returns url
public function test_expired_session_error_is_recognised(): void     // 401 {"error":"EXPIRED_SESSION"} → EnableBankingException, isSessionGone() true, message lacks response body
public function test_aspsps_maps_max_consent_validity(): void         // maximum_consent_validity 15552000 → 15552000
```

- [ ] **Step 2: Run them to verify they fail.** `--filter=EnableBankingClientTest` → FAIL (no class).
- [ ] **Step 3: Implement** with `Http::withToken($this->jwt())->baseUrl(...)->acceptJson()`. Timeouts: 30 s; on 5xx and timeouts, retry twice with a 2 s sleep. Read the key from `key_path`. If the app id or the key is missing, throw a clear `LogicException`.
- [ ] **Step 4: Run the checks.** Expected: green. Commit `feat: Enable Banking API client`.

---

### Task 7: Linking banks and managing own accounts

Spec: „Bankkapcsolat”, „Felhasználók és jogosultságok”.

**Ruling recorded in this plan:** the spec's admin-only „Számlák” settings screen is folded into the „Bankok” page.

- Each owner names their own accounts and turns tracking on or off there.
- The admin can also hide his own accounts there. Hiding only ever applies to admin-owned accounts.
- The admin additionally sees a read-only status list of the member's connections.

**Files:**

- Create `app/Http/Controllers/BankConnectionController.php`:
    - **`index`** renders `banks/index` with props:
        - `connections`: the user's own connections, each with `id, aspsp_name, status, valid_until, last_synced_at, accounts[]`. Each account has `id, name, iban_last4, currency, is_tracked`, plus `is_hidden` for the admin.
        - `otherConnections`: for the admin only, the member's connections as `owner_name, aspsp_name, status, valid_until, last_synced_at`, without accounts.
        - `banks`: `aspsps('HU')` plus `aspsps('LT')` filtered to `Revolut`, cached for 1 day, as `{name, country}` sorted by name.
    - **`store(StartLinkRequest)`** (`aspsp_name`, `aspsp_country` in that list):
        1. `validUntil = now + maximumConsentValiditySeconds - 60 s`;
        2. `state = Str::random(40)`, stored in the session as `bank_link = [state, name, country]`;
        3. returns `Inertia::location($url)`.
    - **`callback(Request)`**:
        - If `error` is present, or `state` doesn't match: redirect to `banks.index` with flash error „A bank nem adott hozzáférést.” / „Érvénytelen visszatérés a banktól.”.
        - Otherwise, `createSession(code)`, then upsert the connection by (`user_id`, `aspsp_name`, `aspsp_country`):
            - set `session_id` and `valid_until`;
            - `status = active`, `consecutive_failures = 0`, `last_error = null`;
            - clear `reminded_10_at`, `reminded_3_at` and `expired_notified_at`.
        - For each account, upsert by `identification_hash`:
            - a new account gets owner = current user, `name` = bank name or „<bank> számla”, and `is_tracked = true`;
            - an existing one keeps its owner, name, flags and dates, and only `provider_uid`, `bank_connection_id`, `iban` and `currency` are updated.
        - Flash „Bankkapcsolat rendben.”.
- Create `app/Http/Controllers/AccountController.php`, with `update(AccountUpdateRequest $r, Account $account)`. It is owner-only (policy): `name` required max 60, `is_tracked` bool. `is_hidden` bool is accepted only when the user is admin and owns the account; otherwise 403.
- Create `app/Policies/AccountPolicy.php` (`update`: owner).
- Modify `routes/web.php` (auth):
    - `GET /banks` → `banks.index`;
    - `POST /banks` → `banks.store`;
    - `GET /bank/callback` → `banks.callback`;
    - `PATCH /accounts/{account}` → `accounts.update`.
- Create `resources/js/pages/banks/index.tsx` („Bankok”):
    - bank picker plus „Bank bekötése”;
    - per connection: status badge (aktív / lejárt / visszavont), „Érvényes eddig: <dátum>”, „Újrakötés” (the same store);
    - per account: editable name, „Követés” switch, and for the admin „Elrejtés” switch;
    - admin: an „A másik felhasználó bankjai” list.
    - Add „Bankok” to the nav.
- Test: `tests/Feature/Banking/BankLinkTest.php` (bind a fake `EnableBankingClient` via the container, or Http::fake).

**Interfaces:**

- Consumes: Task 6 client and DTOs; Task 5 models.
- Produces:
    - route names `banks.index`, `banks.store`, `banks.callback`, `accounts.update`;
    - the invariant that a connection is unique per (user, bank) and an account per `identification_hash`.

- [ ] **Step 1: Write the failing tests.**

```php
public function test_store_redirects_to_bank_and_remembers_state(): void      // Inertia::location to the fake url; session('bank_link.0') is the state sent to startAuthorization
public function test_callback_creates_connection_and_accounts_for_current_user(): void
public function test_callback_rejects_wrong_state(): void                       // no connection created, flash error
public function test_callback_with_error_param_shows_flash(): void
public function test_relink_reuses_accounts_and_resets_connection(): void
{
    // existing connection (status expired, failures 3, reminded_10_at set) + account(identification_hash 'H1', name 'Saját név', is_hidden true, provider_uid 'old')
    // callback → createSession returns account uid 'new', hash 'H1'
    // assert: 1 connection, status active, failures 0, reminded_10_at null; 1 account, name 'Saját név', is_hidden true, provider_uid 'new'
}
public function test_owner_can_rename_and_untrack_own_account(): void
public function test_member_cannot_hide_and_cannot_edit_others_accounts(): void  // member hiding own → 403; member editing admin's account → 403
public function test_admin_sees_member_connection_status_without_accounts(): void // prop otherConnections has owner_name/status, no 'accounts' key
public function test_member_does_not_see_admin_connections(): void                // member's props: no otherConnections key
```

- [ ] **Step 2: Run them to verify they fail.** `--filter=BankLinkTest` → FAIL.
- [ ] **Step 3: Implement** the Files list.
- [ ] **Step 4: Run the checks.** Expected: green. Commit `feat: link banks via Enable Banking and manage own accounts`.

---

### Task 8: Exchange rates (MNB)

Spec: „Pénznem” (the MNB mid-rate on the booking date).

**Files:**

- Create `app/Rates/ExchangeRates.php` (interface): `hufPerUnit(string $currency, CarbonImmutable $date): string` (decimal string). Bind `MnbExchangeRates` in `AppServiceProvider`.
- Create `app/Rates/MnbExchangeRates.php`:
    - For HUF, return `'1'`.
    - Otherwise, read `exchange_rates` for the latest `rate_on <= $date` within 10 days.
    - When there is none, fetch `GetExchangeRates(startDate = date-10d, endDate = date, currencyNames = currency)`: SOAP 1.1 POST to `https://www.mnb.hu/arfolyamok.asmx`, `SOAPAction: "http://www.mnb.hu/webservices/MNBArfolyamServiceSoap/GetExchangeRates"`, namespace `http://www.mnb.hu/webservices/`, dates as `Y-m-d`.
    - Store every `Day/Rate` it returns, then pick again.
    - The result string is XML inside `GetExchangeRatesResult`; parse it a second time. Rate text uses a decimal comma. `huf_per_unit = rate / unit`.
    - Still none: throw `RuntimeException('No MNB rate for <CUR> on <date>')`.
- Test: `tests/Unit/Rates/MnbExchangeRatesTest.php`.

**Interfaces:** Produces `ExchangeRates::hufPerUnit()`. Task 9 converts with `amount_huf_minor = round(amount_minor * hufPerUnit)` via bcmath, half up.

- [ ] **Step 1: Write the failing tests.** Fake the SOAP response with an envelope whose `GetExchangeRatesResult` holds the escaped `<MNBExchangeRates><Day date="2027-01-08"><Rate unit="1" curr="EUR">392,15</Rate></Day></MNBExchangeRates>`.

```php
public function test_parses_rate_with_decimal_comma_and_caches_it(): void   // hufPerUnit('EUR', 2027-01-08) === '392.150000'; second call → Http::assertSentCount(1)
public function test_weekend_uses_last_bank_day(): void                     // ask 2027-01-10 (Sunday) → Friday 2027-01-08 rate
public function test_unit_100_is_divided(): void                             // <Rate unit="100" curr="JPY">250,00</Rate> → '2.500000'
public function test_huf_needs_no_lookup(): void                             // '1', no HTTP
```

- [ ] **Step 2: Watch them fail** (`--filter=MnbExchangeRatesTest`).
- [ ] **Step 3: Implement.**
- [ ] **Step 4: One live check from the dev container.** Call `hufPerUnit('EUR', <last Friday>)` through `php artisan tinker`. Expected: a plausible EUR rate (roughly 350–450). If the live format differs from the fake, fix the parser and the fake together.
- [ ] **Step 5: Run the checks.** Commit `feat: MNB exchange rates`.

---

### Task 9: Ingesting and syncing bank transactions

Spec: „Lekérés”, „Csak könyvelt tételek”, the 24-hour delay.

**Files:**

- Create `app/Banking/TransactionIngestor.php`: `ingest(Account $account, array $items, CarbonImmutable $importedAt): int`. It takes `list<BankTransactionData>` and returns the number of new rows.
    - **`booked_on`** = `transactionDate ?? bookingDate ?? valueDate`.
    - **Amounts:** `amount_minor` = the amount in minor units (bcmath, 2 decimals), negative for a debit. `amount_huf_minor` via `ExchangeRates` on `booked_on`.
    - **`dedup_key`:**
        - `ref:<entryReference>` when present;
        - otherwise `h:<sha1(booked_on|amount_minor|currency|counterparty_name|counterparty_iban|description)>:<n>`, where `n` (0-based) is the occurrence of that hash in this batch.
    - **Insert:** insert-or-ignore on (`account_id`, `dedup_key`). For each new transaction, create one part: the full `amount_huf_minor`, `category_id` null.
    - **`visible_to_member_at`** = `Transaction::memberVisibleAt($account, $importedAt)`.
    - **`source`** = `bank`. `counterparty_iban` is stored normalised (no spaces, upper case).
- Create `app/Banking/BankSync.php`: `syncConnection(BankConnection $c, CarbonImmutable $now): void`. It runs over the connection's tracked accounts that have a `provider_uid`:
    1. `from = last_synced_on ? last_synced_on - 7 days : today(Europe/Budapest) - 365 days`.
    2. `bookedTransactions(uid, from)`, then `ingest`.
    3. `last_synced_on = today`. On the first sync, also `history_cutoff_on = min(booked_on)` of the batch, or today when the batch is empty.
    - **On success:** `consecutive_failures = 0`, `last_error = null`, `last_synced_at = now`.
    - **On an `EnableBankingException` that `isSessionGone()`:** `status = expired`.
    - **On other exceptions:** `consecutive_failures++`, `last_error = errorCode ?? class basename`.
    - Exceptions never escape `syncConnection`.
    - Every failure writes one `Log::warning` line, with the connection id and the error code only.
- Create `app/Console/Commands/SyncBanksCommand.php`: `budget:sync {--connection=}`. It runs `syncConnection` for every `active` connection, or only the given one. It prints only counts. Task 10 adds the transfer detection after the syncs.
- Modify `routes/console.php`: `Schedule::command('budget:sync')->twiceDailyAt(6, 18)->timezone('Europe/Budapest')->withoutOverlapping()`.
- Tests: `tests/Feature/Banking/TransactionIngestorTest.php`, `tests/Feature/Banking/BankSyncTest.php`. Fake `ExchangeRates` returns `'400'` for EUR.

**Interfaces:**

- Consumes: Tasks 5, 6 and 8.
- Produces: `TransactionIngestor::ingest`, `BankSync::syncConnection`, command `budget:sync`, and the connection fields Task 11 reads (`status`, `consecutive_failures`, `last_error`).

- [ ] **Step 1: Write the failing tests.**

```php
// TransactionIngestorTest
public function test_debit_is_negative_and_huf_is_converted(): void          // EUR '10.00' debit → amount_minor -1000, amount_huf_minor -400000, one part with the same huf amount
public function test_booked_on_prefers_transaction_date(): void
public function test_referenced_items_are_not_duplicated(): void               // ingest same batch twice → second returns 0
public function test_identical_unreferenced_items_survive_resync(): void
{
    $coffee = $this->item(entryReference: null, amount: '890.00', date: '2027-01-08', counterparty: 'Kavezo');
    $this->assertSame(2, $this->ingestor->ingest($this->account, [$coffee, $coffee], now()->toImmutable()));
    $this->assertSame(0, $this->ingestor->ingest($this->account, [$coffee, $coffee], now()->toImmutable()));
    $this->assertSame(2, $this->account->transactions()->count());
}
public function test_admin_account_items_are_delayed_for_member(): void       // visible_to_member_at == importedAt + 24h; member-owned account → == importedAt

// BankSyncTest (fake client bound in container)
public function test_first_sync_asks_a_year_back_and_sets_cutoff(): void       // travelTo 2027-01-10; from == 2026-01-10; history_cutoff_on == min booked_on
public function test_next_sync_overlaps_seven_days(): void                     // last_synced_on 2027-01-10 → from 2027-01-03
public function test_untracked_accounts_are_skipped(): void
public function test_failing_connection_does_not_stop_others(): void           // conn A throws ASPSP_ERROR, conn B fine → B synced; A failures 1, last_error 'ASPSP_ERROR'
public function test_gone_session_marks_connection_expired(): void
public function test_sync_command_is_scheduled_twice_daily_in_budapest_time(): void // inspect Schedule events: expression '0 6,18 * * *', timezone Europe/Budapest
```

- [ ] **Step 2: Watch them fail.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run the checks.** Commit `feat: ingest booked bank transactions and sync twice a day`.

---

### Task 10: Own-account transfer detection

Spec: „Automatikus besorolás”, point 1.

**Files:**

- Create `app/Banking/TransferDetector.php`, method `run(): int` (the number of transactions marked). It looks only at transactions whose single part has `category_id` null and `categorized_by` null.
    - **Rule A:** `counterparty_iban` equals the normalised `iban` of any household account (all users, tracked or not) other than the transaction's own account. The transaction becomes a transfer.
    - **Rule B:** an unmarked debit on account X and an unmarked credit on account Y ≠ X, with the same `currency` and the same absolute `amount_minor`, and `booked_on` at most 3 days apart. Both become transfers. Pairing is greedy by smallest date gap, then lowest id; each transaction is paired at most once.
    - **Marking:** a marked part gets `category_id = Category::system('transfer')->id`, `categorized_by = transfer`, `beneficiary_user_id` null.
    - **Hidden accounts:** if one leg's account (or, for Rule A, the counterparty account) is hidden, and the other leg's account is owned by an admin, the other leg's part also gets `is_hidden = true`. The member then doesn't see money moving to an account she can't see.
- Modify `SyncBanksCommand`: call `app(TransferDetector::class)->run()` after the syncs.
- Test: `tests/Feature/Banking/TransferDetectorTest.php`.

**Interfaces:**

- Consumes: Task 5 (`Category::system`).
- Produces: `TransferDetector::run()`. Plan 2's file import calls it too.

- [ ] **Step 1: Write the failing tests.**

```php
public function test_iban_of_own_account_marks_transfer(): void              // CIB debit to UniCredit IBAN (with spaces, lower case) → transfer
public function test_matching_amounts_within_three_days_pair_up(): void      // CIB debit -2000000 on 01-08, Revolut credit +2000000 on 01-09 → both transfer
public function test_four_days_apart_or_different_currency_does_not_pair(): void
public function test_each_leg_pairs_once(): void                              // two equal debits, one credit → exactly 2 marked
public function test_manually_categorized_parts_are_left_alone(): void        // categorized_by manual → untouched
public function test_leg_paired_with_hidden_account_is_hidden_too(): void     // admin CIB debit ↔ admin hidden Revolut credit → CIB part is_hidden; same pair with member-owned visible leg → not hidden
```

- [ ] **Step 2: Watch them fail.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run the checks.** Commit `feat: detect transfers between household accounts`.

---

### Task 11: Bank notifications and the status banner

Spec: „Hozzájárulás lejárata”, „Hibás lekérés”, „Hasznos tartalom”.

**Files:**

- Create notifications, all with `via() => [WebPushChannel::class]` and Hungarian text that names only the bank:
    - `ConsentExpiringSoon(BankConnection $c, int $days)`: „<bank>: a hozzáférés <days> nap múlva lejár. Kösd be újra a Bankok oldalon.” URL `/banks`.
    - `BankConnectionExpired(BankConnection $c)`: „<bank>: a hozzáférés lejárt, a lekérés szünetel. Kösd be újra.”
    - `BankSyncFailing(BankConnection $c)`: „<bank>: a lekérés háromszor egymás után nem sikerült.”
- Create `app/Console/Commands/RemindConsentsCommand.php`: `budget:remind-consents`, scheduled daily at 09:00 Europe/Budapest. For each active connection:
    - `valid_until` at most 10 days away and `reminded_10_at` null → notify the owner and set it;
    - at most 3 days away and `reminded_3_at` null → notify the owner and set it.
- Modify `BankSync`:
    - when it sets `status = expired`, and `expired_notified_at` is null: notify the owner, plus the admin when the owner is not the admin, then set the field;
    - when `consecutive_failures` becomes exactly 3: notify the owner, plus the admin when the owner is not the admin.
- Modify `HandleInertiaRequests::share`: `bankAlerts`, a lazy closure. It is a list of `{connectionId, aspspName, ownerName, kind: 'expiring'|'expired'|'failing', validUntil}`, where expiring = active and ≤ 10 days left, and failing = `consecutive_failures >= 3`.
    - A member gets only her own connections. The admin gets all.
    - Notifications follow the same rule: the member never receives anything about the admin's connections.
- Create `resources/js/components/bank-alert-banner.tsx`, shown in the app layout when `bankAlerts` is non-empty. One line per alert with a link to `banks.index`, e.g. „CIB Bank: a hozzáférés 4 nap múlva lejár.”.
- Tests: `tests/Feature/Banking/BankNotificationsTest.php`.

**Interfaces:**

- Consumes: Task 9 (`BankSync`), Task 3 (push channel).
- Produces: command `budget:remind-consents` and shared prop `bankAlerts`.

- [ ] **Step 1: Write the failing tests.**

```php
public function test_reminders_go_out_once_at_10_and_3_days(): void         // run at 10 days left → 1 notification; run again → 0; at 3 days → 1 more
public function test_sync_failure_notifies_once_at_third_failure(): void    // member-owned conn fails 4 times → BankSyncFailing to member and admin exactly once
public function test_expiry_notifies_owner_and_admin_once(): void
public function test_admin_connection_problems_never_reach_member(): void   // admin conn expired → member gets nothing; member bankAlerts prop empty
public function test_bank_alerts_prop_lists_expiring_and_failing(): void
public function test_remind_command_is_scheduled_daily_at_nine(): void
```

- [ ] **Step 2: Watch them fail.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run the checks.** Commit `feat: consent and sync notifications with a status banner`.

---

### Task 12: Transaction list and hiding

Spec: „Képernyők” 2 (list part only; editing comes in plan 2), „Elrejtés”.

**Files:**

- Create `app/Http/Controllers/TransactionController.php`:
    - **`index(Request)`** renders `transactions/index`. Query params: `month` (`Y-m`, default the current month in Budapest), `account` (an id visible to the user, optional). Props:
        - `month`, `months`: the last 13 months, for the picker.
        - `accounts`: `Account::visibleTo($user)`, as `{id, name, owner_name}`.
        - `transactions`: `Transaction::visibleTo($user)->withVisibleAmount($user)` for that month, newest first, paginated 100. Each row has:
            - `id, booked_on, account_name, counterparty_name, description`;
            - `amount_huf_minor` = `visible_amount_huf_minor`;
            - `currency`;
            - `amount_minor`: for the admin the real value. For a member, it is `round(amount_minor * visible / total)` when the currency isn't HUF; for HUF it is the visible amount.
            - `category_name`: the first visible part's category, or null.
            - Admin only: `is_hidden` (all parts hidden), `hideable` (account owned by this admin).
        - `totals`: `{spending_huf_minor}`, the sum over visible parts in expense categories plus uncategorized parts with a negative amount.
    - **`hide(HideRequest $r, Transaction $t)`** sets every part's `is_hidden = $r->boolean('hidden')`. It requires the user to be admin and to own the account (policy `TransactionPolicy@hide`).
- Modify `routes/web.php`:
    - `GET /transactions` → `transactions.index`;
    - `PATCH /transactions/{transaction}/hidden` → `transactions.hide`;
    - `/` now redirects to `transactions.index`.
    - Delete `pages/home.tsx`, and update `AuthenticationTest` if it asserted the page.
- Create `resources/js/lib/money.ts`: `formatHuf(minor: number): string` (hu-HU, HUF, 0 decimals), `formatMoney(minor: number, currency: string): string`.
- Create `resources/js/pages/transactions/index.tsx` („Tételek”):
    - month picker, account filter, a month total line „Kiadás ebben a hónapban: <összeg>”;
    - a phone-first list: date, counterparty (or description), account, category or „Besorolatlan”, the amount; the original currency is shown in small print when it isn't HUF;
    - admin rows on his own accounts get an eye toggle („Elrejtés” / „Megjelenítés”), and hidden rows are dimmed with a „Rejtett” badge.
    - Add „Tételek” as the first nav item.
- Tests: `tests/Feature/Transactions/TransactionListTest.php`, `resources/js/lib/money.test.ts`.

**Interfaces:**

- Consumes: Task 5 scopes.
- Produces: routes `transactions.index` and `transactions.hide`; `formatHuf`/`formatMoney`, which plans 2–3 reuse.

- [ ] **Step 1: Write the failing tests.**

```php
public function test_member_props_never_contain_hidden_data(): void
{
    // admin CIB tx (2 parts: -1 500 000 visible "Élelmiszer", -1 000 000 hidden), admin hidden account tx, admin in-delay tx, member tx
    // travel past the delay for the first one only
    $props = $this->actingAs($this->member)->get(route('transactions.index', ['month' => '2027-01']))->viewData('page')['props'];
    $json = json_encode($props);
    // only the first tx and the member tx are listed; first tx amount_huf_minor === -1500000
    // no 'is_hidden' / 'hideable' keys anywhere; hidden account name absent from $json; totals.spending_huf_minor counts only visible parts
}
public function test_admin_sees_hidden_rows_flagged(): void
public function test_admin_can_hide_and_unhide_own_transaction(): void
public function test_admin_cannot_hide_member_transaction_and_member_cannot_hide(): void  // 403 both
public function test_non_huf_amount_is_scaled_for_member_when_parts_hidden(): void     // EUR -1000 (huf -400000), half hidden → member amount_minor -500
public function test_month_and_account_filters(): void
public function test_root_redirects_to_transactions(): void
```

```ts
// money.test.ts
expect(formatHuf(24130000)).toBe('241\u00a0300\u00a0Ft');
expect(formatHuf(-89000)).toBe('-890\u00a0Ft');
expect(formatMoney(-1050, 'EUR')).toMatch(/^-10,50\s€$/);
```

- [ ] **Step 2: Watch them fail.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run the checks.** Also check the page manually at 360×740 with a few factory rows (`php artisan tinker`).
- [ ] **Step 5: Commit** `feat: transaction list with hiding`.

---

### Task 13: Go live with the real banks

Spec: „Bankkapcsolat — Előkészítés a vezérlőpulton”, „Titkok”.

**Files:**

- Modify `deploy/budget/compose.yml`: on `app` and `scheduler`, add the key mount (long syntax, so a missing file fails loudly instead of creating a directory):

```yaml
volumes:
    - type: bind
      source: /etc/gellerta/budget-enablebanking.pem
      target: /run/secrets/enablebanking.pem
      read_only: true
      bind:
          create_host_path: false
```

- Modify `deploy/budget/env.example`: `ENABLE_BANKING_KEY_PATH=/run/secrets/enablebanking.pem`, `ENABLE_BANKING_APP_ID=`.
- Modify `README.md`: add a „Bankok bekötése” section covering:
    - the Control Panel app: production, restricted, redirect URL `https://budget.gellerta.cc/bank/callback`;
    - where the key lives (`/etc/gellerta/budget-enablebanking.pem`, 640 root:33);
    - linking the accounts in the Control Panel (each spouse logs in to their own bank);
    - re-linking every 90–180 days from the Bankok page;
    - `journalctl`/`docker compose logs scheduler` for the sync;
    - the PSD2 limit of 4 unattended reads per day per account, which the twice-daily schedule stays under.

- [ ] **Step 1: Owner steps (Enable Banking Control Panel).**
    1. Register a production application in restricted mode, with redirect URL `https://budget.gellerta.cc/bank/callback`, and download its private key.
    2. „Activate by linking accounts”: link all five accounts. The wife logs in to OTP and her Revolut herself.
    3. Copy the key to the server without opening it: `scp -i ~/.ssh/gellerta_vps <key>.pem root@37.120.160.252:/etc/gellerta/budget-enablebanking.pem`. Claude runs this only if the owner names the file path; Claude never reads the key.
    4. Tell Claude the application id. It is not secret.
- [ ] **Step 2: Server.**
    1. `chown root:33 /etc/gellerta/budget-enablebanking.pem && chmod 640 /etc/gellerta/budget-enablebanking.pem`.
    2. Add `ENABLE_BANKING_APP_ID` and `ENABLE_BANKING_KEY_PATH` to `/srv/budget/.env`.
- [ ] **Step 3: Commit, then [deploy]** after the owner's OK: commit `feat(deploy): Enable Banking key and go-live docs`, merge `plan-1` → `master`, push, wait for `deployed <sha>`.
- [ ] **Step 4: Link in the app.**
    - The owner links CIB, Revolut and UniCredit; the wife links OTP and Revolut, each from their own phone via „Bankok”.
    - Expected: five accounts with „aktív” connections. The owner names the accounts and decides tracking and hiding.
- [ ] **Step 5: First sync, counts only.**
    1. On the server: `docker compose -f deploy/budget/compose.yml exec scheduler php artisan budget:sync`.
    2. Then run, via `psql`: `select a.id, count(t.id), min(t.booked_on), max(t.booked_on) from accounts a left join transactions t on t.account_id = a.id group by a.id order by a.id;` and `select count(*) from transaction_parts p join categories c on c.id = p.category_id where c.system_key = 'transfer';`.
    3. Expected: every tracked account has rows, `min(booked_on)` lies about 90 days back, and the transfer count is above 0 (the monthly CIB → UniCredit payment).
    4. Report only these numbers.
- [ ] **Step 6: Owner check.**
    - The owner opens „Tételek” on the phone and confirms that the amounts and partners look right.
    - The wife opens it on her phone and sees her items at once, but none of the owner's items imported in the last 24 h.
    - `docker compose ... logs --since 24h scheduler` shows the 06:00/18:00 runs on the next day.
- [ ] **Step 7: Final review and finish** per the execution skill. After it, tell the owner:
    - Plan 2 (múlt és besorolás) is next.
    - They should download the 12-month exports from CIB, OTP, Revolut and UniCredit now and keep them locally, because CIB only goes back one year.
