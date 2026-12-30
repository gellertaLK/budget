<?php

namespace App\Http\Controllers;

use App\Banking\BankAccountData;
use App\Banking\BankCatalog;
use App\Banking\EnableBankingClient;
use App\Banking\EnableBankingException;
use App\Enums\ConnectionStatus;
use App\Http\Requests\StartLinkRequest;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class BankConnectionController extends Controller
{
    public const int ACCOUNT_NAME_MAX = 60;

    public function index(Request $request, BankCatalog $catalog): Response
    {
        $user = $request->user();
        $aspsps = $catalog->tryAll();

        $props = [
            'banks' => array_map(fn ($a) => ['name' => $a->name, 'country' => $a->country], $aspsps ?? []),
            'banksUnavailable' => $aspsps === null,
            'connections' => BankConnection::query()
                ->visibleTo($user)
                ->where('user_id', $user->id)
                ->with(['accounts' => fn ($query) => $query->visibleTo($user)->where('user_id', $user->id)->orderBy('id')])
                ->orderBy('aspsp_name')->orderBy('id')
                ->get()
                ->map(fn (BankConnection $c) => [
                    'public_id' => $c->public_id,
                    'aspsp_name' => $c->aspsp_name,
                    'aspsp_country' => $c->aspsp_country,
                    'status' => $c->status->value,
                    'valid_until' => $c->valid_until?->toIso8601String(),
                    'last_synced_at' => $c->last_synced_at?->toIso8601String(),
                    'accounts' => $c->accounts->map(fn (Account $a) => [
                        'public_id' => $a->public_id,
                        'name' => $a->name,
                        'iban_last4' => $this->ibanLast4($a->iban),
                        'currency' => $a->currency,
                        'is_tracked' => $a->is_tracked,
                        'can_import_statement' => $user->is_admin && stripos($c->aspsp_name, 'CIB') !== false,
                        ...($user->is_admin ? ['is_hidden' => $a->is_hidden] : []),
                    ])->all(),
                ])->all(),
        ];

        if ($user->is_admin) {
            $props['otherConnections'] = BankConnection::query()
                ->visibleTo($user)
                ->where('user_id', '!=', $user->id)
                ->with('user:id,name')
                ->orderBy('aspsp_name')->orderBy('id')
                ->get()
                ->map(fn (BankConnection $c) => [
                    'owner_name' => $c->user->name,
                    'aspsp_name' => $c->aspsp_name,
                    'status' => $c->status->value,
                    'valid_until' => $c->valid_until?->toIso8601String(),
                    'last_synced_at' => $c->last_synced_at?->toIso8601String(),
                ])->all();
        }

        return Inertia::render('banks/index', $props);
    }

    public function store(StartLinkRequest $request, EnableBankingClient $client): BaseResponse
    {
        $aspsp = $request->aspsp();
        $state = Str::random(40);

        try {
            $url = $client->startAuthorization(
                $aspsp,
                CarbonImmutable::now()->addSeconds($aspsp->maximumConsentValiditySeconds - 60),
                $state,
                route('banks.callback'),
            );
        } catch (EnableBankingException $e) {
            Log::warning('Bank authorization start failed', ['http_status' => $e->httpStatus, 'error_code' => $e->errorCode]);

            return $this->failed('A bankkapcsolat indítása nem sikerült. Próbáld újra később.');
        }

        $request->session()->put('bank_link', [$state, $aspsp->name, $aspsp->country]);

        return Inertia::location($url);
    }

    public function callback(Request $request, EnableBankingClient $client): RedirectResponse
    {
        // One-time use on every outcome.
        $link = $request->session()->pull('bank_link');

        if ($request->query->has('error')) {
            return $this->failed('A bank nem adott hozzáférést.');
        }

        $state = $request->query('state');
        $code = $request->query('code');

        if (! is_array($link) || ! is_string($state) || ! is_string($code) || $code === ''
            || ! is_string($link[0] ?? null) || ! hash_equals($link[0], $state)) {
            return $this->failed('Érvénytelen visszatérés a banktól.');
        }

        try {
            $session = $client->createSession($code);
        } catch (EnableBankingException $e) {
            Log::warning('Bank session creation failed', ['http_status' => $e->httpStatus, 'error_code' => $e->errorCode]);

            return $this->failed('A bankkapcsolat létrehozása nem sikerült.');
        }

        /** @var User $user */
        $user = $request->user();
        [, $bankName, $bankCountry] = $link;

        DB::transaction(function () use ($user, $session, $bankName, $bankCountry): void {
            $connection = BankConnection::query()->updateOrCreate(
                ['user_id' => $user->id, 'aspsp_name' => $bankName, 'aspsp_country' => $bankCountry],
                [
                    'session_id' => $session->sessionId,
                    'valid_until' => $session->validUntil,
                    'status' => ConnectionStatus::Active,
                    'consecutive_failures' => 0,
                    'last_error' => null,
                    'reminded_10_at' => null,
                    'reminded_3_at' => null,
                    'expired_notified_at' => null,
                ],
            );

            foreach ($session->accounts as $data) {
                $this->upsertAccount($user, $connection, $data);
            }

            // Accounts the new session did not return keep their history and flags, but must not be synced
            // with the old session's provider id (the bank would answer with an expiry or a missing account).
            Account::query()
                ->where('bank_connection_id', $connection->id)
                ->whereNotIn('identification_hash', array_map(fn (BankAccountData $a) => $a->identificationHash, $session->accounts))
                ->update(['provider_uid' => null]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bankkapcsolat rendben.']);

        return to_route('banks.index');
    }

    private function upsertAccount(User $user, BankConnection $connection, BankAccountData $data): void
    {
        $existing = Account::query()->where('identification_hash', $data->identificationHash)->first();

        if ($existing && $existing->user_id !== $user->id) {
            // Someone else's account: leave it untouched.
            Log::warning('Bank account belongs to another user, skipped', ['account_id' => $existing->id]);

            return;
        }

        $account = $existing;

        if ($account) {
            // Owner, name, flags and dates stay as the owner set them.
            $account->update([
                'provider_uid' => $data->uid,
                'bank_connection_id' => $connection->id,
                'iban' => $data->iban,
                'currency' => $data->currency,
            ]);

            return;
        }

        Account::create([
            'user_id' => $user->id,
            'bank_connection_id' => $connection->id,
            'identification_hash' => $data->identificationHash,
            'provider_uid' => $data->uid,
            'iban' => $data->iban,
            // AccountUpdateRequest allows 60 characters at most; a longer bank label would break every toggle.
            'name' => mb_substr(filled($data->name) ? $data->name : "{$connection->aspsp_name} számla", 0, self::ACCOUNT_NAME_MAX),
            'currency' => $data->currency,
            'is_tracked' => true,
        ]);
    }

    private function failed(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return to_route('banks.index');
    }

    private function ibanLast4(?string $iban): ?string
    {
        $compact = preg_replace('/\s+/', '', (string) $iban);

        return $compact === '' ? null : substr($compact, -4);
    }
}
