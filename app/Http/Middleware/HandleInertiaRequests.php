<?php

namespace App\Http\Middleware;

use App\Enums\ConnectionStatus;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'username', 'is_admin']),
            ],
            'bankAlerts' => fn (): array => $this->bankAlerts($request),
            'uncategorizedCount' => fn (): int => $this->uncategorizedCount($request->user()),
            'vapidPublicKey' => config('webpush.vapid.public_key'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * One entry per connection that needs attention. Only public ids, names and dates: nothing bank-internal.
     *
     * @return list<array{connectionPublicId: string, aspspName: string, ownerName: string, kind: string, validUntil: string|null, daysLeft: int|null}>
     */
    private function bankAlerts(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        $now = CarbonImmutable::now();
        $query = BankConnection::query()
            ->with('user:id,name')
            ->where('status', '!=', ConnectionStatus::Revoked)
            ->visibleTo($user)
            ->orderBy('id');

        $alerts = [];

        foreach ($query->get() as $connection) {
            $days = $connection->daysLeft($now);

            $kind = match (true) {
                $connection->status === ConnectionStatus::Expired => 'expired',
                $connection->consecutive_failures >= 3 => 'failing',
                $days !== null && $days >= 0 && $days <= 10 => 'expiring',
                default => null,
            };

            if ($kind === null) {
                continue;
            }

            $alerts[] = [
                'connectionPublicId' => $connection->public_id,
                'aspspName' => $connection->aspsp_name,
                'ownerName' => $connection->user->name,
                'kind' => $kind,
                'validUntil' => $connection->valid_until?->toIso8601String(),
                'daysLeft' => $days,
            ];
        }

        return $alerts;
    }

    /** Transactions the user can see with a visible part that has no category, over all months. */
    private function uncategorizedCount(?User $user): int
    {
        if ($user === null) {
            return 0;
        }

        return Transaction::query()
            ->visibleTo($user)
            ->whereHas('parts', fn (Builder $parts) => $parts->visibleTo($user)->whereNull('category_id'))
            ->count();
    }
}
