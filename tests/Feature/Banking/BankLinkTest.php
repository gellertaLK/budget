<?php

namespace Tests\Feature\Banking;

use App\Banking\BankSync;
use App\Enums\ConnectionStatus;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\FakesEnableBanking;
use Tests\TestCase;

class BankLinkTest extends TestCase
{
    use FakesEnableBanking;
    use RefreshDatabase;

    private function fakeApi(array $extra = []): void
    {
        Http::fake($extra + [
            'api.enablebanking.com/aspsps*' => fn (Request $r) => Http::response(['aspsps' => str_contains($r->url(), 'country=LT')
                ? [
                    ['name' => 'Revolut', 'country' => 'LT', 'maximum_consent_validity' => 7776000],
                    ['name' => 'Mas Bank', 'country' => 'LT', 'maximum_consent_validity' => 7776000],
                ]
                : [
                    ['name' => 'Teszt Bank', 'country' => 'HU', 'maximum_consent_validity' => 15552000],
                    ['name' => 'Alfa Bank', 'country' => 'HU', 'maximum_consent_validity' => 15552000],
                ]]),
            'api.enablebanking.com/auth' => Http::response(['url' => 'https://bank.example/auth', 'authorization_id' => 'a']),
        ]);
    }

    private function sessionResponse(array $accounts): array
    {
        return ['api.enablebanking.com/sessions' => Http::response([
            'session_id' => 'sess-1',
            'access' => ['valid_until' => '2027-06-20T10:00:00+00:00'],
            'accounts' => $accounts,
        ])];
    }

    private function callbackSession(): array
    {
        return ['bank_link' => ['state-1', 'Teszt Bank', 'HU']];
    }

    public function test_index_lists_banks_with_revolut_only_from_lt_and_hides_full_iban(): void
    {
        $this->fakeApi();
        $user = User::factory()->create();
        $connection = BankConnection::factory()->for($user)->create(['aspsp_name' => 'Teszt Bank']);
        Account::factory()->create(['user_id' => $user->id, 'bank_connection_id' => $connection->id, 'iban' => 'HU42 1111 2222 3333 4444', 'name' => 'Fo']);

        $this->actingAs($user)->get(route('banks.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('banks/index')
                ->where('banksUnavailable', false)
                ->where('banks', [
                    ['name' => 'Alfa Bank', 'country' => 'HU'],
                    ['name' => 'Revolut', 'country' => 'LT'],
                    ['name' => 'Teszt Bank', 'country' => 'HU'],
                ])
                ->where('connections.0.accounts.0.iban_last4', '4444')
                ->where('connections.0.accounts.0.name', 'Fo')
                ->missing('connections.0.accounts.0.iban')
                ->missing('connections.0.accounts.0.is_hidden'));
    }

    public function test_index_lists_revolut_once_when_the_hungarian_list_already_has_it(): void
    {
        $this->fakeApi([
            'api.enablebanking.com/aspsps*' => fn (Request $r) => Http::response(['aspsps' => str_contains($r->url(), 'country=LT')
                ? [['name' => 'Revolut', 'country' => 'LT', 'maximum_consent_validity' => 7776000]]
                : [
                    ['name' => 'Teszt Bank', 'country' => 'HU', 'maximum_consent_validity' => 15552000],
                    ['name' => 'Revolut', 'country' => 'HU', 'maximum_consent_validity' => 7776000],
                ]]),
        ]);

        $this->actingAs(User::factory()->create())->get(route('banks.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('banks', [
                    ['name' => 'Revolut', 'country' => 'HU'],
                    ['name' => 'Teszt Bank', 'country' => 'HU'],
                ]));
    }

    public function test_index_renders_when_enable_banking_is_not_configured(): void
    {
        config(['services.enablebanking.app_id' => null]);
        Http::fake();

        $this->actingAs(User::factory()->create())->get(route('banks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('banks/index')
                ->where('banks', [])
                ->where('banksUnavailable', true));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'enablebanking.com'));
    }

    public function test_index_renders_when_api_fails_and_does_not_cache_the_failure(): void
    {
        $failing = true;
        Http::fake(['api.enablebanking.com/aspsps*' => function (Request $r) use (&$failing) {
            if ($failing) {
                return Http::response(['error' => 'BOOM'], 400);
            }

            return Http::response(['aspsps' => [
                ['name' => $r['country'] === 'LT' ? 'Revolut' : 'Teszt Bank', 'country' => $r['country'], 'maximum_consent_validity' => 100],
            ]]);
        }]);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('banks.index'))
            ->assertInertia(fn (Assert $page) => $page->where('banksUnavailable', true));

        $failing = false;
        $this->actingAs($user)->get(route('banks.index'))
            ->assertInertia(fn (Assert $page) => $page->where('banksUnavailable', false)->has('banks', 2));
    }

    public function test_store_redirects_to_bank_and_remembers_state(): void
    {
        $this->fakeApi();
        $this->travelTo('2027-01-10 12:00:00');

        $response = $this->actingAs(User::factory()->create())->post(route('banks.store'), ['aspsp_name' => 'Teszt Bank', 'aspsp_country' => 'HU']);

        $response->assertRedirect('https://bank.example/auth');
        $state = session('bank_link.0');
        $this->assertSame(40, strlen($state));
        $this->assertSame(['Teszt Bank', 'HU'], [session('bank_link.1'), session('bank_link.2')]);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.enablebanking.com/auth'
            && $r['state'] === $state
            && $r['redirect_url'] === route('banks.callback')
            && $r['aspsp'] === ['name' => 'Teszt Bank', 'country' => 'HU']
            && $r['access']['valid_until'] === '2027-07-09T11:59:00+00:00'); // 12:00 + 180 days - 60 s
    }

    public function test_store_uses_inertia_location_for_inertia_requests(): void
    {
        $this->fakeApi();

        $this->actingAs(User::factory()->create())
            ->post(route('banks.store'), ['aspsp_name' => 'Revolut', 'aspsp_country' => 'LT'], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://bank.example/auth');
    }

    public function test_store_rejects_bank_not_in_the_list(): void
    {
        $this->fakeApi();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('banks.store'), ['aspsp_name' => 'Mas Bank', 'aspsp_country' => 'LT'])
            ->assertSessionHasErrors('aspsp_name');
        $this->actingAs($user)->post(route('banks.store'), ['aspsp_name' => 'Teszt Bank', 'aspsp_country' => 'LT'])
            ->assertSessionHasErrors('aspsp_name');
        $this->assertNull(session('bank_link'));
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/auth'));
    }

    public function test_callback_creates_connection_and_accounts_for_current_user(): void
    {
        $this->fakeApi($this->sessionResponse([
            ['uid' => 'u1', 'identification_hash' => 'H1', 'account_id' => ['iban' => 'HU00 1111'], 'name' => 'Teszt Elek', 'details' => 'Folyoszamla', 'currency' => 'HUF'],
            ['uid' => 'u2', 'identification_hash' => 'H2', 'name' => 'Teszt Elek', 'currency' => 'EUR'],
        ]));
        $user = User::factory()->create();

        $this->actingAs($user)->withSession($this->callbackSession())
            ->get(route('banks.callback', ['code' => 'c1', 'state' => 'state-1']))
            ->assertRedirect(route('banks.index'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Bankkapcsolat rendben.']);

        $connection = BankConnection::sole();
        $this->assertSame([$user->id, 'Teszt Bank', 'HU', 'sess-1', ConnectionStatus::Active], [$connection->user_id, $connection->aspsp_name, $connection->aspsp_country, $connection->session_id, $connection->status]);
        $this->assertSame('2027-06-20 10:00:00', $connection->valid_until->utc()->format('Y-m-d H:i:s'));

        $accounts = Account::orderBy('identification_hash')->get();
        $this->assertCount(2, $accounts);
        $this->assertSame([$user->id, $connection->id, 'u1', 'HU00 1111', 'Folyoszamla', 'HUF', true, false], [$accounts[0]->user_id, $accounts[0]->bank_connection_id, $accounts[0]->provider_uid, $accounts[0]->iban, $accounts[0]->name, $accounts[0]->currency, $accounts[0]->is_tracked, $accounts[0]->is_hidden]);
        $this->assertSame(['Teszt Bank számla', 'EUR', null], [$accounts[1]->name, $accounts[1]->currency, $accounts[1]->iban]);
        $this->assertNull(session('bank_link'));
    }

    public function test_callback_rejects_wrong_state(): void
    {
        $this->fakeApi();

        $this->actingAs(User::factory()->create())->withSession($this->callbackSession())
            ->get(route('banks.callback', ['code' => 'c1', 'state' => 'other']))
            ->assertRedirect(route('banks.index'))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Érvénytelen visszatérés a banktól.']);

        $this->assertSame(0, BankConnection::count());
        $this->assertNull(session('bank_link'));
        Http::assertNothingSent();
    }

    public function test_callback_without_session_entry_counts_as_wrong_state(): void
    {
        $this->fakeApi();

        $this->actingAs(User::factory()->create())
            ->get(route('banks.callback', ['code' => 'c1', 'state' => 'state-1']))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Érvénytelen visszatérés a banktól.']);

        $this->assertSame(0, BankConnection::count());
        Http::assertNothingSent();
    }

    public function test_callback_with_error_param_shows_flash_and_consumes_state(): void
    {
        $this->fakeApi();

        $this->actingAs(User::factory()->create())->withSession($this->callbackSession())
            ->get(route('banks.callback', ['error' => 'access_denied', 'state' => 'state-1']))
            ->assertRedirect(route('banks.index'))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'A bank nem adott hozzáférést.']);

        $this->assertSame(0, BankConnection::count());
        $this->assertNull(session('bank_link'));
        Http::assertNothingSent();
    }

    public function test_callback_survives_session_creation_failure_without_logging_bank_data(): void
    {
        $this->fakeApi(['api.enablebanking.com/sessions' => Http::response(['error' => 'ALREADY_AUTHORIZED', 'message' => 'Teszt Titok'], 422)]);
        $logged = [];
        Log::listen(function ($e) use (&$logged) {
            $logged[] = $e->message.json_encode($e->context);
        });

        $this->actingAs(User::factory()->create())->withSession($this->callbackSession())
            ->get(route('banks.callback', ['code' => 'c1', 'state' => 'state-1']))
            ->assertRedirect(route('banks.index'))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'A bankkapcsolat létrehozása nem sikerült.']);

        $this->assertSame(0, BankConnection::count());
        $this->assertNull(session('bank_link'));
        $this->assertStringContainsString('ALREADY_AUTHORIZED', implode(' ', $logged));
        $this->assertStringNotContainsString('Teszt Titok', implode(' ', $logged));
    }

    public function test_bank_list_survives_a_serializing_cache_store(): void
    {
        config(['cache.default' => 'database']);
        $this->fakeApi();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('banks.index'))->assertOk();
        $this->actingAs($user)->get(route('banks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('banks', 3)->where('banksUnavailable', false));
        $this->actingAs($user)->post(route('banks.store'), ['aspsp_name' => 'Teszt Bank', 'aspsp_country' => 'HU'])
            ->assertRedirect('https://bank.example/auth');
    }

    public function test_store_survives_authorization_failure(): void
    {
        $this->fakeApi(['api.enablebanking.com/auth' => Http::response(['error' => 'BOOM', 'message' => 'Teszt Titok'], 422)]);
        $logged = [];
        Log::listen(function ($e) use (&$logged) {
            $logged[] = $e->message.json_encode($e->context);
        });

        $this->actingAs(User::factory()->create())->post(route('banks.store'), ['aspsp_name' => 'Teszt Bank', 'aspsp_country' => 'HU'])
            ->assertRedirect(route('banks.index'))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'A bankkapcsolat indítása nem sikerült. Próbáld újra később.']);

        $this->assertNull(session('bank_link'));
        $this->assertStringContainsString('BOOM', implode(' ', $logged));
        $this->assertStringNotContainsString('Teszt Titok', implode(' ', $logged));
    }

    public function test_callback_leaves_another_users_account_untouched(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create();
        $adminConnection = BankConnection::factory()->for($admin)->create();
        $account = Account::factory()->hidden()->create([
            'user_id' => $admin->id, 'bank_connection_id' => $adminConnection->id, 'identification_hash' => 'H1', 'provider_uid' => 'orig',
        ]);
        $this->fakeApi($this->sessionResponse([
            ['uid' => 'new', 'identification_hash' => 'H1', 'currency' => 'HUF'],
        ]));

        $this->actingAs($member)->withSession($this->callbackSession())
            ->get(route('banks.callback', ['code' => 'c1', 'state' => 'state-1']))
            ->assertRedirect(route('banks.index'));

        $account->refresh();
        $this->assertSame([$admin->id, $adminConnection->id, 'orig', true], [$account->user_id, $account->bank_connection_id, $account->provider_uid, $account->is_hidden]);
        $this->assertSame(1, Account::count());
        $this->assertSame(0, Account::where('user_id', $member->id)->count());
    }

    public function test_relink_reuses_accounts_and_resets_connection(): void
    {
        $user = User::factory()->admin()->create();
        $connection = BankConnection::factory()->for($user)->create([
            'aspsp_name' => 'Teszt Bank', 'aspsp_country' => 'HU', 'status' => ConnectionStatus::Expired,
            'consecutive_failures' => 3, 'last_error' => 'EXPIRED_SESSION',
            'reminded_10_at' => now(), 'reminded_3_at' => now(), 'expired_notified_at' => now(),
        ]);
        Account::factory()->create([
            'user_id' => $user->id, 'bank_connection_id' => $connection->id, 'identification_hash' => 'H1',
            'name' => 'Saját név', 'is_hidden' => true, 'is_tracked' => false, 'provider_uid' => 'old', 'iban' => 'OLD', 'currency' => 'HUF',
        ]);
        $this->fakeApi($this->sessionResponse([
            ['uid' => 'new', 'identification_hash' => 'H1', 'account_id' => ['iban' => 'HU99 9999'], 'name' => 'Bank neve', 'currency' => 'EUR'],
        ]));

        $this->actingAs($user)->withSession($this->callbackSession())
            ->get(route('banks.callback', ['code' => 'c1', 'state' => 'state-1']))
            ->assertRedirect(route('banks.index'));

        $connection = BankConnection::sole();
        $this->assertSame([ConnectionStatus::Active, 0, null, null, null, null], [$connection->status, $connection->consecutive_failures, $connection->last_error, $connection->reminded_10_at, $connection->reminded_3_at, $connection->expired_notified_at]);
        $account = Account::sole();
        $this->assertSame(['Saját név', true, false, 'new', 'HU99 9999', 'EUR', $user->id], [$account->name, $account->is_hidden, $account->is_tracked, $account->provider_uid, $account->iban, $account->currency, $account->user_id]);
    }

    public function test_relink_clears_provider_uid_of_accounts_the_new_session_did_not_return(): void
    {
        $user = User::factory()->admin()->create();
        $connection = BankConnection::factory()->for($user)->create([
            'aspsp_name' => 'Teszt Bank', 'aspsp_country' => 'HU', 'status' => ConnectionStatus::Expired,
        ]);
        $kept = Account::factory()->create([
            'user_id' => $user->id, 'bank_connection_id' => $connection->id, 'identification_hash' => 'H1',
            'provider_uid' => 'old-1', 'currency' => 'HUF', 'last_synced_on' => '2027-01-01', 'history_cutoff_on' => '2026-06-01',
        ]);
        $dropped = Account::factory()->create([
            'user_id' => $user->id, 'bank_connection_id' => $connection->id, 'identification_hash' => 'H2',
            'provider_uid' => 'old-2', 'name' => 'Megmarad', 'is_hidden' => true, 'is_tracked' => true, 'currency' => 'HUF',
        ]);
        $this->fakeApi($this->sessionResponse([
            ['uid' => 'new-1', 'identification_hash' => 'H1', 'currency' => 'HUF'],
        ]) + ['api.enablebanking.com/accounts/*' => Http::response(['transactions' => []])]);

        $this->actingAs($user)->withSession($this->callbackSession())
            ->get(route('banks.callback', ['code' => 'c1', 'state' => 'state-1']))
            ->assertRedirect(route('banks.index'));

        $this->assertSame('new-1', $kept->refresh()->provider_uid);
        $dropped->refresh();
        $this->assertNull($dropped->provider_uid);
        $this->assertSame(['Megmarad', true, true], [$dropped->name, $dropped->is_hidden, $dropped->is_tracked]);

        $this->app->make(BankSync::class)->syncConnection($connection->refresh(), CarbonImmutable::now());

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/accounts/new-1/transactions'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/accounts/old-2'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/accounts/old-1'));
    }

    public function test_callback_truncates_a_long_bank_account_name_to_the_validated_length(): void
    {
        $this->fakeApi($this->sessionResponse([
            ['uid' => 'u1', 'identification_hash' => 'H1', 'details' => str_repeat('Á', 90), 'currency' => 'HUF'],
        ]));
        $user = User::factory()->create();

        $this->actingAs($user)->withSession($this->callbackSession())
            ->get(route('banks.callback', ['code' => 'c1', 'state' => 'state-1']));

        $account = Account::sole();
        $this->assertSame(60, mb_strlen($account->name));

        $this->actingAs($user)
            ->patch(route('accounts.update', $account), ['name' => $account->name, 'is_tracked' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($account->refresh()->is_tracked);
    }

    public function test_non_numeric_ids_in_routes_are_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch('/accounts/abc', ['name' => 'X', 'is_tracked' => true])->assertNotFound();
        $this->actingAs($admin)->patch('/transactions/abc/hidden', ['hidden' => true])->assertNotFound();
    }

    public function test_owner_can_rename_and_untrack_own_account(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->patch(route('accounts.update', $account), ['name' => 'Uj nev', 'is_tracked' => false])
            ->assertRedirect();

        $account->refresh();
        $this->assertSame(['Uj nev', false], [$account->name, $account->is_tracked]);
    }

    public function test_account_update_uses_the_public_id(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $admin->id, 'name' => 'Regi']);

        $this->assertTrue(Str::isUuid($account->public_id));
        $this->assertStringContainsString($account->public_id, route('accounts.update', $account));

        $this->actingAs($admin)->patch("/accounts/{$account->id}", ['name' => 'Szam', 'is_tracked' => true])->assertNotFound();
        $this->actingAs($admin)->patch("/accounts/{$account->public_id}", ['name' => 'Uj', 'is_tracked' => true])->assertRedirect();
        $this->assertSame('Uj', $account->refresh()->name);

        $account->update(['is_hidden' => true]);
        $this->actingAs($member)->patch("/accounts/{$account->public_id}", ['name' => 'Hack', 'is_tracked' => true])->assertNotFound();
        $this->assertSame('Uj', $account->refresh()->name);
    }

    public function test_account_update_validates_name(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->patch(route('accounts.update', $account), ['name' => str_repeat('a', 61), 'is_tracked' => true])
            ->assertSessionHasErrors('name');
        $this->actingAs($user)->patch(route('accounts.update', $account), ['name' => '', 'is_tracked' => true])
            ->assertSessionHasErrors('name');
    }

    public function test_admin_can_hide_own_account(): void
    {
        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)->patch(route('accounts.update', $account), ['name' => 'X', 'is_tracked' => true, 'is_hidden' => true])
            ->assertRedirect();

        $this->assertTrue($account->refresh()->is_hidden);
    }

    public function test_member_cannot_hide_and_cannot_edit_others_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create();
        $own = Account::factory()->create(['user_id' => $member->id]);
        $adminsAccount = Account::factory()->create(['user_id' => $admin->id, 'name' => 'Admin']);

        $this->actingAs($member)->patch(route('accounts.update', $own), ['name' => 'X', 'is_tracked' => true, 'is_hidden' => true])->assertForbidden();
        $this->actingAs($member)->patch(route('accounts.update', $own), ['name' => 'X', 'is_tracked' => true, 'is_hidden' => false])->assertForbidden();
        $this->actingAs($member)->patch(route('accounts.update', $adminsAccount), ['name' => 'X', 'is_tracked' => true])->assertForbidden();
        $this->actingAs($admin)->patch(route('accounts.update', $own), ['name' => 'X', 'is_tracked' => true, 'is_hidden' => true])->assertForbidden();

        $this->assertFalse($own->refresh()->is_hidden);
        $this->assertSame('Admin', $adminsAccount->refresh()->name);
    }

    public function test_admin_sees_member_connection_status_without_accounts(): void
    {
        $this->fakeApi();
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create(['name' => 'Anna']);
        $connection = BankConnection::factory()->for($member)->create(['aspsp_name' => 'Alfa Bank', 'status' => ConnectionStatus::Expired]);
        Account::factory()->create(['user_id' => $member->id, 'bank_connection_id' => $connection->id]);
        $own = BankConnection::factory()->for($admin)->create();
        Account::factory()->hidden()->create(['user_id' => $admin->id, 'bank_connection_id' => $own->id]);

        $this->actingAs($admin)->get(route('banks.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('otherConnections', 1)
                ->where('otherConnections.0.owner_name', 'Anna')
                ->where('otherConnections.0.aspsp_name', 'Alfa Bank')
                ->where('otherConnections.0.status', 'expired')
                ->missing('otherConnections.0.accounts')
                ->has('connections', 1)
                ->where('connections.0.accounts.0.is_hidden', true));
    }

    public function test_member_does_not_see_admin_connections(): void
    {
        $this->fakeApi();
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create();
        BankConnection::factory()->for($admin)->create();
        BankConnection::factory()->for($member)->create();

        $this->actingAs($member)->get(route('banks.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('connections', 1)
                ->missing('otherConnections'));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('banks.index'))->assertRedirect('/login');
        $this->get(route('banks.callback'))->assertRedirect('/login');
    }
}
