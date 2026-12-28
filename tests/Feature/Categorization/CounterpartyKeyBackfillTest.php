<?php

namespace Tests\Feature\Categorization;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CounterpartyKeyBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_backfills_existing_transactions(): void
    {
        $account = Account::factory()->create(['user_id' => User::factory()->create()]);
        $migration = require database_path('migrations/2026_12_30_000001_add_counterparty_key_to_transactions_table.php');

        // Postgres DDL is transactional, so this stays inside the test transaction.
        $migration->down();
        $this->assertFalse(Schema::hasColumn('transactions', 'counterparty_key'));

        $now = now()->utc()->format('Y-m-d H:i:sP');
        $insert = fn (string $ref, ?string $name, ?string $description): int => DB::table('transactions')->insertGetId([
            'account_id' => $account->id,
            'booked_on' => '2027-01-08',
            'amount_minor' => -1000,
            'currency' => 'HUF',
            'amount_huf_minor' => -1000,
            'counterparty_name' => $name,
            'description' => $description,
            'dedup_key' => 'ref:'.$ref,
            'source' => 'bank',
            'imported_at' => $now,
            'visible_to_member_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $named = $insert('a', 'LIDL 0123 BUDAPEST', null);
        $described = $insert('b', null, "Kártyás vásárlás\nKAVEZO 12");
        $numeric = $insert('c', '12345678', null);

        $migration->up();

        $keys = DB::table('transactions')->pluck('counterparty_key', 'id');
        $this->assertSame('LIDL', $keys[$named]);
        $this->assertSame('KAVEZO', $keys[$described]);
        $this->assertNull($keys[$numeric]);
    }
}
