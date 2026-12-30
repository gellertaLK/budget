<?php

namespace Tests\Feature\Categorization;

use App\Categorization\Categorizer;
use App\Categorization\CounterpartyKey;
use App\Enums\CategorizedBy;
use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Enums\Direction;
use App\Enums\RuleBeneficiary;
use App\Enums\RuleField;
use App\Enums\RuleOperator;
use App\Models\Account;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategorizerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Account $adminAccount;

    private Account $memberAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
        $this->adminAccount = Account::factory()->create(['user_id' => $this->admin->id]);
        $this->memberAccount = Account::factory()->create(['user_id' => $this->member->id]);
    }

    private function expense(string $name, DefaultBeneficiary $default = DefaultBeneficiary::Shared): Category
    {
        return Category::factory()->create(['name' => $name, 'type' => CategoryType::Expense, 'default_beneficiary' => $default]);
    }

    /**
     * A single-part item; the key follows the name unless the attributes set it.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $part
     */
    private function item(Account $account, ?string $name, array $attributes = [], array $part = []): Transaction
    {
        $amount = $attributes['amount_huf_minor'] ?? $attributes['amount_minor'] ?? -150000;

        $transaction = Transaction::factory()->forAccount($account)->create([
            'counterparty_name' => $name,
            'counterparty_key' => CounterpartyKey::from($name, null),
            'booked_on' => '2027-01-10',
            'amount_minor' => $amount,
            'amount_huf_minor' => $amount,
            ...$attributes,
        ]);

        TransactionPart::factory()->create(['transaction_id' => $transaction->id, 'amount_huf_minor' => $amount, ...$part]);

        return $transaction;
    }

    /**
     * A manual choice on the given key, for learning.
     *
     * @param  array<string, mixed>  $part
     */
    private function manual(Account $account, string $key, Category $category, string $bookedOn, array $part = []): Transaction
    {
        return $this->item($account, ucfirst(strtolower($key)), ['counterparty_key' => $key, 'booked_on' => $bookedOn], [
            'category_id' => $category->id,
            'categorized_by' => CategorizedBy::Manual,
            ...$part,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function rule(Category $category, string $pattern, array $attributes = []): CategorizationRule
    {
        return CategorizationRule::factory()->create(['category_id' => $category->id, 'pattern' => $pattern, ...$attributes]);
    }

    private function part(Transaction $transaction): TransactionPart
    {
        return $transaction->parts()->firstOrFail();
    }

    private function assertUncategorized(Transaction $transaction): void
    {
        $part = $this->part($transaction);
        $this->assertNull($part->category_id);
        $this->assertNull($part->categorized_by);
    }

    private function categorize(?string $counterpartyKey = null): int
    {
        return app(Categorizer::class)->run($counterpartyKey);
    }

    public function test_first_matching_rule_by_sort_wins(): void
    {
        $food = $this->expense('Élelmiszer');
        $other = $this->expense('Egyéb');
        $this->rule($other, 'lidl', ['sort' => 20]);
        $this->rule($food, 'lidl', ['sort' => 10]);
        $this->rule($other, 'spar', ['sort' => 5]);
        $new = $this->item($this->adminAccount, 'LIDL 0123 BUDAPEST');
        $stale = $this->item($this->adminAccount, 'Lidl Kft', part: ['category_id' => $other->id, 'categorized_by' => CategorizedBy::Rule]);

        $this->assertSame(2, $this->categorize());

        foreach ([$new, $stale] as $transaction) {
            $part = $this->part($transaction);
            $this->assertSame($food->id, $part->category_id);
            $this->assertSame(CategorizedBy::Rule, $part->categorized_by);
            $this->assertFalse($part->is_hidden);
        }

        $this->assertSame(0, $this->categorize());
    }

    public function test_rule_conditions_account_direction_and_amount_band_narrow_the_match(): void
    {
        $otherAccount = Account::factory()->create(['user_id' => $this->admin->id]);
        $fuel = $this->expense('Üzemanyag');
        $this->rule($fuel, 'mol', [
            'account_id' => $this->adminAccount->id,
            'direction' => Direction::Debit,
            'amount_min_huf_minor' => 500000,
            'amount_max_huf_minor' => 2000000,
        ]);

        $atMin = $this->item($this->adminAccount, 'MOL Töltőállomás', ['amount_minor' => -500000]);
        $atMax = $this->item($this->adminAccount, 'MOL Töltőállomás', ['amount_minor' => -2000000]);
        $foreign = $this->item($this->adminAccount, 'MOL Töltőállomás', ['currency' => 'EUR', 'amount_minor' => -3000, 'amount_huf_minor' => -1200000]);
        $below = $this->item($this->adminAccount, 'MOL Töltőállomás', ['amount_minor' => -499999]);
        $above = $this->item($this->adminAccount, 'MOL Töltőállomás', ['amount_minor' => -2000001]);
        $credit = $this->item($this->adminAccount, 'MOL Töltőállomás', ['amount_minor' => 1000000]);
        $elsewhere = $this->item($otherAccount, 'MOL Töltőállomás', ['amount_minor' => -1000000]);

        $this->assertSame(3, $this->categorize());

        foreach ([$atMin, $atMax, $foreign] as $matched) {
            $this->assertSame($fuel->id, $this->part($matched)->category_id);
        }
        foreach ([$below, $above, $credit, $elsewhere] as $unmatched) {
            $this->assertUncategorized($unmatched);
        }
    }

    public function test_matching_ignores_case_and_accents(): void
    {
        $food = $this->expense('Élelmiszer');
        $cafe = $this->expense('Kávé');
        $this->rule($food, 'lidl');
        $this->rule($cafe, 'Kávézó a sarkon', ['operator' => RuleOperator::Equals]);
        $lidl = $this->item($this->adminAccount, 'LIDL ÁRUHÁZ');
        $kavezo = $this->item($this->adminAccount, 'KAVEZO  A  SARKON');

        $this->assertSame(2, $this->categorize());

        $this->assertSame($food->id, $this->part($lidl)->category_id);
        $this->assertSame($cafe->id, $this->part($kavezo)->category_id);
    }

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

    public function test_fields_and_operators_select_what_is_compared(): void
    {
        $category = $this->expense('Ajándék');
        $transaction = new Transaction([
            'account_id' => $this->adminAccount->id,
            'amount_minor' => -150000,
            'amount_huf_minor' => -150000,
            'counterparty_name' => 'Kis Bolt Kft',
            'counterparty_key' => 'KIS BOLT',
            'description' => "Kártyás vásárlás\nAjándék csomag",
        ]);
        $withoutName = new Transaction([...$transaction->getAttributes(), 'counterparty_name' => null]);
        $matches = fn (RuleField $field, RuleOperator $operator, string $pattern, Transaction $subject): bool => (new CategorizationRule([
            'field' => $field, 'operator' => $operator, 'pattern' => $pattern, 'category_id' => $category->id,
        ]))->matches($subject);

        $this->assertTrue($matches(RuleField::Counterparty, RuleOperator::Contains, 'bolt', $transaction));
        $this->assertFalse($matches(RuleField::Description, RuleOperator::Contains, 'bolt', $transaction));
        $this->assertTrue($matches(RuleField::Any, RuleOperator::Contains, 'bolt', $transaction));

        $this->assertFalse($matches(RuleField::Counterparty, RuleOperator::Contains, 'csomag', $transaction));
        $this->assertTrue($matches(RuleField::Description, RuleOperator::Contains, 'ajándék csomag', $transaction));
        $this->assertTrue($matches(RuleField::Any, RuleOperator::Contains, 'csomag', $transaction));

        $this->assertTrue($matches(RuleField::Counterparty, RuleOperator::Equals, 'kis bolt kft', $transaction));
        // The key counts as well as the name.
        $this->assertTrue($matches(RuleField::Counterparty, RuleOperator::Equals, 'kis bolt', $transaction));
        $this->assertFalse($matches(RuleField::Counterparty, RuleOperator::Equals, 'kis', $transaction));
        $this->assertTrue($matches(RuleField::Description, RuleOperator::Equals, 'kártyás vásárlás ajándék csomag', $transaction));
        $this->assertFalse($matches(RuleField::Description, RuleOperator::Equals, 'ajándék csomag', $transaction));

        // Without a name the counterparty is the key.
        $this->assertTrue($matches(RuleField::Counterparty, RuleOperator::Equals, 'kis bolt', $withoutName));
        $this->assertFalse($matches(RuleField::Counterparty, RuleOperator::Contains, 'kft', $withoutName));

        $this->assertFalse($matches(RuleField::Any, RuleOperator::Contains, '', $transaction));
    }

    public function test_rule_beneficiary_defaults_and_payer_resolve_per_account_owner(): void
    {
        $clothes = $this->expense('Ruházat', DefaultBeneficiary::Payer);
        $food = $this->expense('Élelmiszer');
        $salary = Category::factory()->create(['name' => 'Fizetés', 'type' => CategoryType::Income, 'default_beneficiary' => null]);
        $this->rule($clothes, 'zara');
        $this->rule($food, 'lidl');
        $this->rule($food, 'dm', ['beneficiary' => RuleBeneficiary::Payer]);
        $this->rule($clothes, 'hm', ['beneficiary' => RuleBeneficiary::Shared]);
        $this->rule($clothes, 'decathlon', ['beneficiary' => RuleBeneficiary::User, 'beneficiary_user_id' => $this->member->id]);
        $this->rule($salary, 'munkaado', ['beneficiary' => RuleBeneficiary::Payer]);

        $expected = [
            [$this->item($this->adminAccount, 'ZARA'), $this->admin->id],
            [$this->item($this->memberAccount, 'ZARA'), $this->member->id],
            [$this->item($this->memberAccount, 'LIDL', part: ['beneficiary_user_id' => $this->member->id]), null],
            [$this->item($this->adminAccount, 'DM'), $this->admin->id],
            [$this->item($this->memberAccount, 'DM'), $this->member->id],
            [$this->item($this->memberAccount, 'HM'), null],
            [$this->item($this->adminAccount, 'DECATHLON'), $this->member->id],
            [$this->item($this->memberAccount, 'DECATHLON'), $this->member->id],
            [$this->item($this->adminAccount, 'MUNKAADO', ['amount_minor' => 50000000], [
                'category_id' => $food->id, 'categorized_by' => CategorizedBy::Rule, 'beneficiary_user_id' => $this->admin->id,
            ]), null],
        ];

        $this->assertSame(count($expected), $this->categorize());

        foreach ($expected as [$transaction, $beneficiary]) {
            $this->assertSame($beneficiary, $this->part($transaction)->beneficiary_user_id, $transaction->counterparty_name);
        }
        $this->assertSame($salary->id, $this->part($expected[8][0])->category_id);
    }

    public function test_learning_copies_category_and_maps_beneficiary_from_newest_manual_part(): void
    {
        $food = $this->expense('Élelmiszer');
        $gift = $this->expense('Ajándék');
        $clothes = $this->expense('Ruházat');
        $books = $this->expense('Könyv');
        $salary = Category::factory()->create(['name' => 'Fizetés', 'type' => CategoryType::Income, 'default_beneficiary' => null]);

        // BOLT: the newest choice was for its own payer.
        $this->manual($this->adminAccount, 'BOLT', $gift, '2027-01-01');
        $this->manual($this->adminAccount, 'BOLT', $clothes, '2027-01-05', ['beneficiary_user_id' => $this->admin->id]);
        // PIAC: same day, the higher id wins; shared stays shared.
        $this->manual($this->memberAccount, 'PIAC', $gift, '2027-01-04');
        $this->manual($this->memberAccount, 'PIAC', $food, '2027-01-04');
        // KONYV: a book the member bought for the admin stays the admin's.
        $this->manual($this->memberAccount, 'KONYV', $books, '2027-01-02', ['beneficiary_user_id' => $this->admin->id]);
        // MUNKA: an income category never carries a beneficiary.
        $this->manual($this->adminAccount, 'MUNKA', $salary, '2027-01-02', ['beneficiary_user_id' => $this->admin->id]);

        $boltForMember = $this->item($this->memberAccount, 'Bolt', ['counterparty_key' => 'BOLT', 'booked_on' => '2027-01-03']);
        $boltForAdmin = $this->item($this->adminAccount, 'Bolt', ['counterparty_key' => 'BOLT'], ['is_hidden' => true]);
        $piac = $this->item($this->adminAccount, 'Piac', ['counterparty_key' => 'PIAC']);
        $konyv = $this->item($this->memberAccount, 'Konyv', ['counterparty_key' => 'KONYV']);
        $munka = $this->item($this->adminAccount, 'Munka', ['counterparty_key' => 'MUNKA', 'amount_minor' => 50000000]);

        $this->assertSame(5, $this->categorize());

        foreach ([
            [$boltForMember, $clothes, $this->member->id],
            [$boltForAdmin, $clothes, $this->admin->id],
            [$piac, $food, null],
            [$konyv, $books, $this->admin->id],
            [$munka, $salary, null],
        ] as [$transaction, $category, $beneficiary]) {
            $part = $this->part($transaction);
            $this->assertSame($category->id, $part->category_id);
            $this->assertSame($beneficiary, $part->beneficiary_user_id);
            $this->assertSame(CategorizedBy::Learned, $part->categorized_by);
        }
        $this->assertTrue($this->part($boltForAdmin)->is_hidden);

        $this->assertSame(0, $this->categorize());
    }

    public function test_learning_ignores_parts_the_owner_cannot_see(): void
    {
        $gift = $this->expense('Ajándék');
        $hiddenAccount = Account::factory()->hidden()->create(['user_id' => $this->admin->id]);
        $this->manual($this->adminAccount, 'BOLT', $gift, '2027-01-05', ['is_hidden' => true]);
        $this->manual($hiddenAccount, 'TITOK', $gift, '2027-01-05');
        $fresh = $this->manual($this->adminAccount, 'FRISS', $gift, '2027-01-05');
        $fresh->update(['visible_to_member_at' => now()->addHours(Transaction::MEMBER_DELAY_HOURS)]);

        $memberItems = [
            $this->item($this->memberAccount, 'Bolt', ['counterparty_key' => 'BOLT']),
            $this->item($this->memberAccount, 'Titok', ['counterparty_key' => 'TITOK']),
            $this->item($this->memberAccount, 'Friss', ['counterparty_key' => 'FRISS']),
        ];
        $adminItem = $this->item($this->adminAccount, 'Bolt', ['counterparty_key' => 'BOLT'], ['is_hidden' => true]);

        $this->assertSame(1, $this->categorize());

        foreach ($memberItems as $memberItem) {
            $this->assertUncategorized($memberItem);
        }
        $part = $this->part($adminItem);
        $this->assertSame($gift->id, $part->category_id);
        $this->assertSame(CategorizedBy::Learned, $part->categorized_by);
        $this->assertTrue($part->is_hidden);
    }

    public function test_visible_items_learn_only_from_visible_sources(): void
    {
        $food = $this->expense('Élelmiszer');
        $gift = $this->expense('Ajándék');
        $hiddenAccount = Account::factory()->hidden()->create(['user_id' => $this->admin->id]);
        $this->manual($this->adminAccount, 'BOLT', $food, '2027-01-01');
        $this->manual($this->adminAccount, 'BOLT', $gift, '2027-01-05', ['is_hidden' => true]);
        $this->manual($hiddenAccount, 'KINCS', $gift, '2027-01-05');

        $visible = $this->item($this->adminAccount, 'Bolt', ['counterparty_key' => 'BOLT']);
        $hiddenPart = $this->item($this->adminAccount, 'Bolt', ['counterparty_key' => 'BOLT'], ['is_hidden' => true]);
        $onHiddenAccount = $this->item($hiddenAccount, 'Bolt', ['counterparty_key' => 'BOLT']);
        $visibleKincs = $this->item($this->adminAccount, 'Kincs', ['counterparty_key' => 'KINCS']);

        $this->assertSame(3, $this->categorize());

        $part = $this->part($visible);
        $this->assertSame($food->id, $part->category_id);
        $this->assertSame(CategorizedBy::Learned, $part->categorized_by);
        $this->assertFalse($part->is_hidden);

        $part = $this->part($hiddenPart);
        $this->assertSame($gift->id, $part->category_id);
        $this->assertSame(CategorizedBy::Learned, $part->categorized_by);
        $this->assertTrue($part->is_hidden);

        $this->assertSame($gift->id, $this->part($onHiddenAccount)->category_id);
        $this->assertUncategorized($visibleKincs);
    }

    public function test_learning_ignores_split_transactions_as_sources(): void
    {
        $food = $this->expense('Élelmiszer');
        $gift = $this->expense('Ajándék');
        $this->manual($this->adminAccount, 'BOLT', $food, '2027-01-01');
        $split = Transaction::factory()->forAccount($this->adminAccount)->create([
            'counterparty_name' => 'Bolt', 'counterparty_key' => 'BOLT', 'booked_on' => '2027-01-05',
        ]);
        foreach ([$gift, $gift] as $sort => $category) {
            TransactionPart::factory()->create([
                'transaction_id' => $split->id, 'category_id' => $category->id, 'categorized_by' => CategorizedBy::Manual, 'sort' => $sort,
            ]);
        }
        $candidate = $this->item($this->adminAccount, 'Bolt', ['counterparty_key' => 'BOLT']);

        $this->assertSame(1, $this->categorize());

        $this->assertSame($food->id, $this->part($candidate)->category_id);
    }

    public function test_hiding_rule_hides_admin_items_and_never_touches_member_accounts(): void
    {
        $gift = $this->expense('Ajándék');
        $this->rule($gift, 'ékszer', ['hides' => true]);
        $adminItem = $this->item($this->adminAccount, 'Ékszer Bolt');
        $memberItem = $this->item($this->memberAccount, 'Ékszer Bolt');

        $this->assertSame(1, $this->categorize());

        $part = $this->part($adminItem);
        $this->assertSame($gift->id, $part->category_id);
        $this->assertSame(CategorizedBy::Rule, $part->categorized_by);
        $this->assertTrue($part->is_hidden);

        $memberPart = $this->part($memberItem);
        $this->assertUncategorized($memberItem);
        $this->assertNull($memberPart->beneficiary_user_id);
        $this->assertFalse($memberPart->is_hidden);
    }

    public function test_unhiding_a_rule_hidden_item_survives_the_next_run(): void
    {
        $gift = $this->expense('Ajándék');
        $this->rule($gift, 'ékszer', ['hides' => true]);
        $item = $this->item($this->adminAccount, 'Ékszer Bolt');
        $this->categorize();
        $this->assertTrue($this->part($item)->is_hidden);

        $this->actingAs($this->admin)->patch(route('transactions.hide', $item), ['hidden' => false])->assertRedirect();
        $this->categorize();

        $part = $this->part($item);
        $this->assertFalse($part->is_hidden);
        $this->assertSame(CategorizedBy::Manual, $part->categorized_by);
        $this->assertSame($gift->id, $part->category_id);
    }

    public function test_counterparty_rule_matches_the_key_as_well_as_the_name(): void
    {
        $video = $this->expense('Streaming');
        $food = $this->expense('Élelmiszer');
        $this->rule($video, 'NETFLIX COM');
        $this->rule($food, 'AUCHAN ORS VEZER', ['operator' => RuleOperator::Equals]);
        $netflix = $this->item($this->adminAccount, 'NETFLIX.COM');
        $auchan = $this->item($this->adminAccount, 'AUCHAN 0012 BUDAPEST ORS VEZER');

        $this->assertSame(2, $this->categorize());

        $this->assertSame($video->id, $this->part($netflix)->category_id);
        $this->assertSame($food->id, $this->part($auchan)->category_id);
    }

    public function test_rerun_never_touches_manual_or_transfer_parts(): void
    {
        $food = $this->expense('Élelmiszer');
        $gift = $this->expense('Ajándék');
        $transfer = Category::factory()->create(['type' => CategoryType::Transfer, 'default_beneficiary' => null, 'system_key' => 'transfer']);
        $this->rule($food, 'bolt', ['hides' => true]);
        $this->manual($this->adminAccount, 'BOLT', $gift, '2027-01-01', ['beneficiary_user_id' => $this->member->id]);
        $this->item($this->adminAccount, 'Bolt', part: ['category_id' => $transfer->id, 'categorized_by' => CategorizedBy::Transfer]);
        $this->item($this->adminAccount, 'Bolt', part: ['categorized_by' => CategorizedBy::Manual]);
        $split = Transaction::factory()->forAccount($this->adminAccount)->create(['counterparty_name' => 'Bolt', 'counterparty_key' => 'BOLT']);
        TransactionPart::factory()->count(2)->create(['transaction_id' => $split->id]);
        $before = TransactionPart::query()->orderBy('id')->get()->toArray();

        $this->assertSame(0, $this->categorize());
        $this->assertSame(0, $this->categorize('BOLT'));

        $this->assertSame($before, TransactionPart::query()->orderBy('id')->get()->toArray());
    }

    public function test_automatic_part_without_a_match_goes_back_to_uncategorized(): void
    {
        $food = $this->expense('Élelmiszer');
        $rule = $this->rule($food, 'bolt', ['beneficiary' => RuleBeneficiary::Payer]);
        $byRule = $this->item($this->adminAccount, 'Bolt', part: ['is_hidden' => true]);
        $this->assertSame(1, $this->categorize());
        $this->assertSame($this->admin->id, $this->part($byRule)->beneficiary_user_id);
        $rule->delete();
        $byLearning = $this->item($this->memberAccount, 'Piac', part: [
            'category_id' => $food->id, 'categorized_by' => CategorizedBy::Learned, 'beneficiary_user_id' => $this->member->id,
        ]);
        $untouched = $this->item($this->adminAccount, 'Egyéb');

        $this->assertSame(2, $this->categorize());

        foreach ([$byRule, $byLearning] as $transaction) {
            $this->assertUncategorized($transaction);
            $this->assertNull($this->part($transaction)->beneficiary_user_id);
        }
        $this->assertTrue($this->part($byRule)->is_hidden);
        $this->assertFalse($this->part($byLearning)->is_hidden);
        $this->assertUncategorized($untouched);
    }

    public function test_deleting_a_hiding_rule_keeps_items_hidden(): void
    {
        $gift = $this->expense('Ajándék');
        $rule = $this->rule($gift, 'ékszer', ['hides' => true]);
        $item = $this->item($this->adminAccount, 'Ékszer Bolt');
        $this->categorize();
        $this->assertTrue($this->part($item)->is_hidden);

        $rule->delete();

        $this->assertSame(1, $this->categorize());
        $this->assertUncategorized($item);
        $this->assertTrue($this->part($item)->is_hidden);

        // A rule that does not hide takes the item over, and it stays hidden.
        $other = $this->expense('Egyéb');
        $this->rule($other, 'ékszer');

        $this->assertSame(1, $this->categorize());
        $this->assertSame($other->id, $this->part($item)->category_id);
        $this->assertTrue($this->part($item)->is_hidden);
    }

    public function test_run_scoped_to_a_counterparty_key_changes_only_that_key(): void
    {
        $food = $this->expense('Élelmiszer');
        $this->manual($this->adminAccount, 'LIDL', $food, '2027-01-01');
        $this->manual($this->adminAccount, 'SPAR', $food, '2027-01-01');
        $lidl = $this->item($this->memberAccount, 'Lidl', ['counterparty_key' => 'LIDL']);
        $spar = $this->item($this->memberAccount, 'Spar', ['counterparty_key' => 'SPAR']);

        $this->assertSame(1, $this->categorize('LIDL'));

        $this->assertSame($food->id, $this->part($lidl)->category_id);
        $this->assertUncategorized($spar);

        $this->assertSame(1, $this->categorize());
        $this->assertSame($food->id, $this->part($spar)->category_id);
    }

    public function test_categorize_command_prints_the_count(): void
    {
        $this->rule($this->expense('Élelmiszer'), 'lidl');
        $this->item($this->adminAccount, 'LIDL');

        $this->artisan('budget:categorize')->expectsOutput('1 tétel besorolva')->assertSuccessful();
    }
}
