<?php

namespace Tests\Feature\Categorization;

use App\Categorization\RuleMatches;
use App\Enums\CategorizedBy;
use App\Enums\RuleField;
use App\Enums\RuleMatchStatus;
use App\Enums\RuleOperator;
use App\Models\Account;
use App\Models\CategorizationRule;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RuleMatchesTest extends TestCase
{
    use RefreshDatabase;

    private Account $adminAccount;

    private Account $memberAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminAccount = Account::factory()->create(['user_id' => User::factory()->admin()->create()->id]);
        $this->memberAccount = Account::factory()->create(['user_id' => User::factory()->create()->id]);
    }

    /**
     * @param  list<CategorizedBy|null>  $parts
     * @param  array<string, mixed>  $attributes
     */
    private function item(?string $name, array $parts = [null], ?Account $account = null, array $attributes = []): Transaction
    {
        $transaction = Transaction::factory()->forAccount($account ?? $this->adminAccount)->create([
            'counterparty_name' => $name,
            'counterparty_key' => null,
            'description' => null,
            ...$attributes,
        ]);

        foreach ($parts as $categorizedBy) {
            TransactionPart::factory()->create(['transaction_id' => $transaction->id, 'categorized_by' => $categorizedBy]);
        }

        return $transaction;
    }

    /** @param array<string, mixed> $attributes */
    private function rule(string $pattern, array $attributes = []): CategorizationRule
    {
        return CategorizationRule::factory()->create(['pattern' => $pattern, ...$attributes]);
    }

    public function test_lists_only_matching_transactions_keyed_by_id(): void
    {
        $lidl = $this->item('LIDL');
        $this->item('SPAR');

        $matches = (new RuleMatches)->for($this->rule('LIDL'));

        $this->assertSame([$lidl->id], array_keys($matches));
        $this->assertSame(RuleMatchStatus::ThisRule, $matches[$lidl->id]->status);
    }

    public function test_split_transaction_is_split(): void
    {
        $split = $this->item('LIDL', [null, null]);

        $this->assertSame(RuleMatchStatus::Split, (new RuleMatches)->for($this->rule('LIDL'))[$split->id]->status);
    }

    public function test_transfer_and_manual_parts(): void
    {
        $transfer = $this->item('LIDL', [CategorizedBy::Transfer]);
        $manual = $this->item('LIDL', [CategorizedBy::Manual]);

        $matches = (new RuleMatches)->for($this->rule('LIDL'));

        $this->assertSame(RuleMatchStatus::Transfer, $matches[$transfer->id]->status);
        $this->assertSame(RuleMatchStatus::Manual, $matches[$manual->id]->status);
    }

    public function test_earlier_matching_rule_takes_it(): void
    {
        $item = $this->item('LIDL');
        $a = $this->rule('LID', ['sort' => 10]);
        $b = $this->rule('LIDL', ['sort' => 20]);

        $forB = (new RuleMatches)->for($b)[$item->id];
        $this->assertSame(RuleMatchStatus::OtherRule, $forB->status);
        $this->assertSame($a->id, $forB->otherRuleId);
        $this->assertSame(RuleMatchStatus::ThisRule, (new RuleMatches)->for($a)[$item->id]->status);
    }

    public function test_equal_sort_lower_id_counts_as_earlier(): void
    {
        $item = $this->item('LIDL');
        $first = $this->rule('LID', ['sort' => 10]);
        $second = $this->rule('LIDL', ['sort' => 10]);

        $forSecond = (new RuleMatches)->for($second)[$item->id];
        $this->assertSame(RuleMatchStatus::OtherRule, $forSecond->status);
        $this->assertSame($first->id, $forSecond->otherRuleId);
        $this->assertSame(RuleMatchStatus::ThisRule, (new RuleMatches)->for($first)[$item->id]->status);
    }

    public function test_earlier_hiding_rule_on_member_account_does_not_take_it(): void
    {
        $item = $this->item('LIDL', account: $this->memberAccount);
        $this->rule('LID', ['sort' => 10, 'hides' => true]);
        $later = $this->rule('LIDL', ['sort' => 20]);

        $this->assertSame(RuleMatchStatus::ThisRule, (new RuleMatches)->for($later)[$item->id]->status);
    }

    public function test_hiding_rule_on_member_account_has_no_effect(): void
    {
        $item = $this->item('LIDL', account: $this->memberAccount);
        $admin = $this->item('LIDL');

        $matches = (new RuleMatches)->for($this->rule('LIDL', ['hides' => true]));

        $this->assertSame(RuleMatchStatus::NoEffect, $matches[$item->id]->status);
        $this->assertSame(RuleMatchStatus::ThisRule, $matches[$admin->id]->status);
    }

    public function test_hiding_rule_on_member_account_ignores_later_rules(): void
    {
        $item = $this->item('LIDL', account: $this->memberAccount);
        $hiding = $this->rule('LID', ['sort' => 10, 'hides' => true]);
        $this->rule('LIDL', ['sort' => 20]);

        $match = (new RuleMatches)->for($hiding)[$item->id];

        $this->assertSame(RuleMatchStatus::NoEffect, $match->status);
        $this->assertNull($match->otherRuleId);
    }

    public function test_learned_and_uncategorized_count_as_this_rule(): void
    {
        $learned = $this->item('LIDL', [CategorizedBy::Learned]);
        $rule = $this->item('LIDL', [CategorizedBy::Rule]);
        $none = $this->item('LIDL', [null]);
        $noParts = $this->item('LIDL', []);

        $matches = (new RuleMatches)->for($this->rule('LIDL'));

        foreach ([$learned, $rule, $none, $noParts] as $transaction) {
            $this->assertSame(RuleMatchStatus::ThisRule, $matches[$transaction->id]->status);
        }
    }

    public function test_empty_operator_rule_matches_items_without_text(): void
    {
        $blank = $this->item(null);
        $this->item('LIDL');

        $matches = (new RuleMatches)->for($this->rule('', ['field' => RuleField::Any, 'operator' => RuleOperator::Empty]));

        $this->assertSame([$blank->id], array_keys($matches));
    }
}
