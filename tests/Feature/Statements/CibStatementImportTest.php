<?php

namespace Tests\Feature\Statements;

use App\Enums\Direction;
use App\Enums\RuleField;
use App\Enums\RuleOperator;
use App\Enums\TransactionSource;
use App\Models\Account;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\ThresholdReached;
use App\Statements\Cib\CibStatementImport;
use App\Statements\IngestLock;
use App\Statements\StatementException;
use App\Statements\StatementFileReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ArmsThresholds;
use Tests\Support\CibStatementFixture;
use Tests\TestCase;

class CibStatementImportTest extends TestCase
{
    use ArmsThresholds;
    use RefreshDatabase;

    private const IBAN = 'HU12 3456 7890 1234 5678 9012 3456';

    private const SHOP = ['11773016-12345678', 'Minta Bolt Kft.', 'Kozlemeny: rendeles 42'];

    private const SHOP_DESCRIPTION = '11773016-12345678 Minta Bolt Kft. rendeles 42';

    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    private function file(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'stm');
        file_put_contents($path, $contents);
        $this->paths[] = $path;

        return $path;
    }

    private function account(): Account
    {
        return Account::factory()->create(['iban' => str_replace(' ', '', self::IBAN)]);
    }

    private function september(string $iban = self::IBAN): CibStatementFixture
    {
        return CibStatementFixture::new($iban, '2026-09-01', '2026-09-30', 10000000);
    }

    /** @param array<string, mixed> $attributes */
    private function bankRow(Account $account, string $bookedOn, int $amountMinor, array $attributes = []): Transaction
    {
        return Transaction::factory()->forAccount($account)->create($attributes + [
            'booked_on' => $bookedOn,
            'amount_minor' => $amountMinor,
            'amount_huf_minor' => $amountMinor,
            'source' => TransactionSource::Bank,
        ]);
    }

    private function import(): CibStatementImport
    {
        return $this->app->make(CibStatementImport::class);
    }

    private function lockIsFree(): bool
    {
        $probe = Cache::lock(IngestLock::NAME, 1);
        if (! $probe->get()) {
            return false;
        }
        $probe->release();

        return true;
    }

    public function test_preview_counts_items_before_the_cutoff_only(): void
    {
        $account = $this->account();
        $this->bankRow($account, '2026-09-30', -100000);
        $this->bankRow($account, '2026-10-02', -200000);
        $path = $this->file($this->september()
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -1234500, self::SHOP)
            ->item('2026-09-29', '2026-09-28', 'Kimeno azonnali utalas; IA26092900002', -300000, self::SHOP)
            ->item('2026-09-30', '2026-09-30', 'Kimeno azonnali utalas; IA26093000003', -400000, self::SHOP)
            ->pdf());

        $reports = $this->import()->preview($account, [$path]);

        $this->assertCount(1, $reports);
        $this->assertSame([
            'index' => 0,
            'error' => null,
            'period_from' => '2026-09-01',
            'period_to' => '2026-09-30',
            'items' => 3,
            'to_import' => 2,
            'from_bank' => 1,
            'already_loaded' => 0,
            'compared' => 1,
            'matched' => 0,
            'same_key' => 0,
            'same_text' => 0,
        ], $reports[0]->toArray());
        $this->assertSame(2, Transaction::query()->count());
    }

    public function test_overlap_comparison_counts_matches_keys_and_texts(): void
    {
        $account = $this->account();
        $this->bankRow($account, '2026-09-20', -100000, [
            'counterparty_name' => 'Minta Bolt Kft.',
            'counterparty_key' => 'MINTA BOLT',
            'description' => self::SHOP_DESCRIPTION,
        ]);
        $this->bankRow($account, '2026-09-21', -200000, [
            'counterparty_name' => 'Minta Bolt Kft.',
            'counterparty_key' => 'MINTA BOLT',
            'description' => '11773016-12345678 Minta Bolt Kft. rendeles 42 XK7',
        ]);
        $path = $this->file($this->september()
            ->item('2026-09-20', '2026-09-20', 'Kimeno azonnali utalas; IA26092000001', -100000, self::SHOP)
            ->item('2026-09-21', '2026-09-21', 'Kimeno azonnali utalas; IA26092100002', -200000, self::SHOP)
            ->item('2026-09-22', '2026-09-22', 'Kimeno azonnali utalas; IA26092200003', -300000, self::SHOP)
            ->pdf());

        $report = $this->import()->preview($account, [$path])[0];

        $this->assertSame(3, $report->items);
        $this->assertSame(0, $report->toImport);
        $this->assertSame(3, $report->fromBank);
        $this->assertSame(3, $report->compared);
        $this->assertSame(2, $report->matched);
        $this->assertSame(2, $report->sameKey);
        $this->assertSame(1, $report->sameText);
    }

    public function test_items_just_before_the_cutoff_that_the_bank_already_has_are_skipped(): void
    {
        $account = $this->account();
        $this->bankRow($account, '2026-09-30', -500000);
        $path = $this->file($this->september()
            ->item('2026-09-28', '2026-09-28', 'Kimeno azonnali utalas; IA26092800001', -500000, self::SHOP)
            ->pdf());

        $report = $this->import()->preview($account, [$path])[0];

        $this->assertSame(1, $report->fromBank);
        $this->assertSame(0, $report->toImport);
        $this->assertSame(0, $report->compared);
        $this->assertSame(0, $this->import()->import($account, [$path]));
    }

    public function test_an_item_well_before_the_cutoff_is_imported_even_if_the_bank_has_the_same_amount(): void
    {
        $account = $this->account();
        $this->bankRow($account, '2026-09-30', -500000);
        $path = $this->file($this->september()
            ->item('2026-09-24', '2026-09-24', 'Kimeno azonnali utalas; IA26092400001', -500000, self::SHOP)
            ->item('2026-09-27', '2026-09-27', 'Kimeno azonnali utalas; IA26092700002', -500000, self::SHOP)
            ->item('2026-09-28', '2026-09-28', 'Kimeno azonnali utalas; IA26092800003', -500000, self::SHOP)
            ->pdf());

        $report = $this->import()->preview($account, [$path])[0];

        // 09-24 is outside the 5 days; 09-27 pairs with the bank row; 09-28 finds it already paired.
        $this->assertSame(2, $report->toImport);
        $this->assertSame(1, $report->fromBank);
    }

    public function test_without_bank_items_everything_is_importable(): void
    {
        $account = $this->account();
        $path = $this->file($this->september()
            ->item('2026-09-28', '2026-09-28', 'Kimeno azonnali utalas; IA26092800001', -500000, self::SHOP)
            ->item('2026-09-30', '2026-09-30', 'Bejovo jovairas; BJ26093000002', 25000000, ['Teszt Elek', 'Kozlemeny: fizetes'])
            ->pdf());

        $report = $this->import()->preview($account, [$path])[0];

        $this->assertNull($report->error);
        $this->assertSame(2, $report->items);
        $this->assertSame(2, $report->toImport);
        $this->assertSame(0, $report->fromBank);
        $this->assertSame(0, $report->compared);
    }

    public function test_file_rows_do_not_set_the_cutoff(): void
    {
        $account = $this->account();
        $this->bankRow($account, '2026-09-05', -500000, ['source' => TransactionSource::File]);
        $path = $this->file($this->september()
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -500000, self::SHOP)
            ->pdf());

        $this->assertSame(1, $this->import()->preview($account, [$path])[0]->toImport);
    }

    public function test_a_statement_of_another_account_is_refused(): void
    {
        $account = $this->account();
        $other = $this->file($this->september('HU98 7654 3210 9876 5432 1098 7654')
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -500000, self::SHOP)
            ->pdf());
        $own = $this->file($this->september()
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -500000, self::SHOP)
            ->pdf());

        $reports = $this->import()->preview($account, [$other, $own]);

        $this->assertSame('Ez a kivonat nem ehhez a számlához tartozik.', $reports[0]->error);
        $this->assertSame(0, $reports[0]->toImport);
        $this->assertNull($reports[1]->error);
        $this->assertSame(1, $reports[1]->index);
        $this->assertSame(1, $reports[1]->toImport);
    }

    public function test_import_inserts_file_items_then_categorizes(): void
    {
        $this->travelTo('2026-12-30 10:00:00');
        $account = $this->account();
        $category = Category::factory()->create();
        CategorizationRule::factory()->create(['category_id' => $category->id, 'pattern' => 'minta bolt']);
        $path = $this->file($this->september()
            ->item('2026-09-10', '2026-09-09', 'Kimeno azonnali utalas; IA26091000001', -1234500, self::SHOP)
            ->item('2026-09-14', '2026-09-12', 'Bejovo jovairas; BJ26091400002', 25000000, ['Teszt Elek', 'Kozlemeny: fizetes'])
            ->pdf());

        $this->assertSame(2, $this->import()->import($account, [$path]));

        $rows = Transaction::query()->with('parts')->orderBy('booked_on')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['2026-09-10', '2026-09-14'], $rows->map(fn (Transaction $row) => $row->booked_on->toDateString())->all());
        $this->assertSame([-1234500, 25000000], $rows->pluck('amount_minor')->all());
        foreach ($rows as $row) {
            $this->assertSame(TransactionSource::File, $row->source);
            $this->assertSame($account->id, $row->account_id);
            $this->assertCount(1, $row->parts);
            $this->assertSame($row->amount_huf_minor, $row->parts[0]->amount_huf_minor);
        }
        $this->assertSame('Minta Bolt Kft.', $rows[0]->counterparty_name);
        $this->assertSame(self::SHOP_DESCRIPTION, $rows[0]->description);
        $this->assertSame('2026-12-30 10:00:00', $rows[0]->imported_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame($category->id, $rows[0]->parts[0]->category_id);
        $this->assertNull($rows[1]->parts[0]->category_id);
        $this->assertTrue($this->lockIsFree());
    }

    public function test_the_same_statement_twice_adds_nothing(): void
    {
        $account = $this->account();
        $path = $this->file($this->september()
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -500000, self::SHOP)
            ->item('2026-09-11', '2026-09-11', 'Kimeno azonnali utalas; IA26091100002', -600000, self::SHOP)
            ->pdf());

        $twice = $this->import()->preview($account, [$path, $path]);
        $this->assertSame([2, 0], [$twice[0]->toImport, $twice[0]->alreadyLoaded]);
        $this->assertSame([0, 2], [$twice[1]->toImport, $twice[1]->alreadyLoaded]);

        $this->assertSame(2, $this->import()->import($account, [$path, $path]));
        $this->assertSame(2, Transaction::query()->count());

        $again = $this->import()->preview($account, [$path])[0];
        $this->assertSame(2, $again->alreadyLoaded);
        $this->assertSame(0, $again->toImport);

        $this->assertSame(0, $this->import()->import($account, [$path]));
        $this->assertSame(2, Transaction::query()->count());
    }

    public function test_a_retry_that_imports_nothing_still_categorizes_the_files_rows(): void
    {
        $account = $this->account();
        $category = Category::factory()->create();
        $path = $this->file($this->september()
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -500000, self::SHOP)
            ->pdf());
        $this->assertSame(1, $this->import()->import($account, [$path]));

        // The first run died before categorizing: a rule now exists and the row is still uncategorized.
        CategorizationRule::factory()->create(['category_id' => $category->id, 'pattern' => 'minta bolt']);
        $this->assertNull(Transaction::query()->with('parts')->first()->parts[0]->category_id);

        $this->assertSame(0, $this->import()->import($account, [$path]));

        $this->assertSame($category->id, Transaction::query()->with('parts')->first()->parts[0]->category_id);
    }

    public function test_import_refuses_while_a_sync_holds_the_lock(): void
    {
        $account = $this->account();
        $path = $this->file($this->september()
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -500000, self::SHOP)
            ->pdf());
        $this->assertTrue(Cache::lock(IngestLock::NAME, 300)->get());

        try {
            $this->import()->import($account, [$path]);
            $this->fail('The import ran while the lock was held.');
        } catch (StatementException $e) {
            $this->assertSame('Épp banki lekérés fut, próbáld újra pár perc múlva.', $e->getMessage());
        }

        $this->assertSame(0, Transaction::query()->count());
        $this->assertFalse($this->lockIsFree());
    }

    public function test_import_refuses_when_a_file_has_an_error(): void
    {
        $account = $this->account();
        $good = $this->file($this->september()
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -500000, self::SHOP)
            ->pdf());
        $bad = $this->file('hello');

        $reports = $this->import()->preview($account, [$good, $bad]);
        $this->assertNull($reports[0]->error);
        $this->assertSame('A fájl nem olvasható PDF.', $reports[1]->error);
        $this->assertNull($reports[1]->periodFrom);

        try {
            $this->import()->import($account, [$good, $bad]);
            $this->fail('The import ran with a broken file.');
        } catch (StatementException $e) {
            $this->assertSame('Javítsd vagy vedd ki a hibás fájlt.', $e->getMessage());
        }

        $this->assertSame(0, Transaction::query()->count());
        $this->assertTrue($this->lockIsFree());
    }

    public function test_loan_items_are_imported_without_text_and_match_the_empty_rule(): void
    {
        $account = $this->account();
        $loan = Category::factory()->create();
        CategorizationRule::factory()->create([
            'category_id' => $loan->id,
            'field' => RuleField::Any,
            'operator' => RuleOperator::Empty,
            'pattern' => '',
            'direction' => Direction::Debit,
            'amount_min_huf_minor' => 1500000,
            'amount_max_huf_minor' => 2500000,
        ]);
        $path = $this->file($this->september()
            ->item('2026-09-03', '2026-09-03', 'HITEL TORLESZTES; HT26090300008', -2000000, [])
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -2000000, self::SHOP)
            ->pdf());

        $this->assertSame(2, $this->import()->import($account, [$path]));

        $row = Transaction::query()->with('parts')->orderBy('booked_on')->firstOrFail();
        $this->assertNull($row->counterparty_name);
        $this->assertSame('', $row->description);
        $this->assertSame($loan->id, $row->parts[0]->category_id);
        $this->assertNull(Transaction::query()->with('parts')->orderByDesc('booked_on')->firstOrFail()->parts[0]->category_id);
    }

    public function test_reports_are_statement_file_reports_in_file_order(): void
    {
        $account = $this->account();
        $path = $this->file($this->september()
            ->item('2026-09-10', '2026-09-10', 'Kimeno azonnali utalas; IA26091000001', -500000, self::SHOP)
            ->pdf());

        $reports = $this->import()->preview($account, [$this->file('hello'), $path]);

        $this->assertContainsOnlyInstancesOf(StatementFileReport::class, $reports);
        $this->assertSame([0, 1], array_map(fn (StatementFileReport $report) => $report->index, $reports));
    }

    public function test_import_checks_thresholds(): void
    {
        $this->travelTo('2026-12-30 10:00:00');
        $account = $this->account();
        $admin = User::factory()->admin()->create();
        $this->armCrossedThreshold($admin);
        $path = $this->file($this->september()
            ->item('2026-09-10', '2026-09-09', 'Kimeno azonnali utalas; IA26091000001', -1234500, self::SHOP)
            ->pdf());

        $this->import()->import($account, [$path]);

        Notification::assertSentToTimes($admin, ThresholdReached::class, 1);
    }
}
