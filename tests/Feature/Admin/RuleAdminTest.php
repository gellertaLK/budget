<?php

namespace Tests\Feature\Admin;

use App\Categorization\CounterpartyKey;
use App\Enums\CategorizedBy;
use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Enums\RuleBeneficiary;
use App\Enums\RuleOperator;
use App\Models\Account;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ArmsThresholds;
use Tests\TestCase;

class RuleAdminTest extends TestCase
{
    use ArmsThresholds;
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function expense(string $name = 'Élelmiszer', DefaultBeneficiary $default = DefaultBeneficiary::Shared): Category
    {
        return Category::factory()->create([
            'name' => $name, 'type' => CategoryType::Expense, 'default_beneficiary' => $default, 'sort' => 10,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(Category $category, array $overrides = []): array
    {
        return [
            'field' => 'counterparty',
            'operator' => 'contains',
            'pattern' => 'LIDL',
            'account_id' => null,
            'direction' => null,
            'amount_min' => '',
            'amount_max' => '',
            'category_id' => $category->id,
            'beneficiary' => null,
            'beneficiary_user_id' => null,
            'hides' => false,
            ...$overrides,
        ];
    }

    private function uncategorizedItem(Account $account, string $name, int $amount = -250000): Transaction
    {
        $transaction = Transaction::factory()->forAccount($account)->create([
            'counterparty_name' => $name,
            'counterparty_key' => strtoupper(strtok($name, ' ')),
            'amount_minor' => $amount,
            'amount_huf_minor' => $amount,
        ]);
        TransactionPart::factory()->create([
            'transaction_id' => $transaction->id, 'amount_huf_minor' => $amount, 'category_id' => null,
        ]);

        return $transaction;
    }

    public function test_member_gets_403_on_every_rule_route(): void
    {
        $member = User::factory()->create();
        $rule = CategorizationRule::factory()->create();
        $category = $rule->category;

        $this->actingAs($member);

        $this->get(route('admin.rules.index'))->assertForbidden();
        $this->get(route('admin.rules.create'))->assertForbidden();
        $this->post(route('admin.rules.store'), $this->payload($category))->assertForbidden();
        $this->get(route('admin.rules.edit', $rule))->assertForbidden();
        $this->put(route('admin.rules.update', $rule), $this->payload($category))->assertForbidden();
        $this->put(route('admin.rules.order'), ['ids' => [$rule->id]])->assertForbidden();
        $this->delete(route('admin.rules.destroy', $rule))->assertForbidden();

        $this->assertModelExists($rule);
        $this->assertSame(1, CategorizationRule::query()->count());
    }

    public function test_member_props_never_carry_rules(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create();
        $category = $this->expense();
        CategorizationRule::factory()->create(['pattern' => 'TITKOSMINTA', 'category_id' => $category->id, 'hides' => true]);
        $account = Account::factory()->create(['user_id' => $member->id]);
        $this->uncategorizedItem($account, 'Valami Bolt');

        $this->actingAs($member)->get(route('transactions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('transactions/index'));

        $props = json_encode($this->actingAs($member)->get(route('transactions.index'))->viewData('page')['props']);
        $this->assertStringNotContainsString('TITKOSMINTA', $props);
        $this->assertStringNotContainsString('hides', $props);
        $this->assertStringNotContainsString('pattern', $props);
        $this->assertStringNotContainsString('rules', $props);

        // The admin's own list does carry them.
        $this->actingAs($admin)->get(route('admin.rules.index'))
            ->assertInertia(fn (Assert $page) => $page->component('admin/rules/index')->has('rules', 1));
    }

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

    public function test_store_validates(): void
    {
        $admin = $this->admin();
        $category = $this->expense();
        $account = Account::factory()->create();
        $user = User::factory()->create();

        $post = fn (array $overrides) => $this->actingAs($admin)->post(route('admin.rules.store'), $this->payload($category, $overrides));

        $post(['pattern' => ''])->assertSessionHasErrors('pattern');
        $post(['pattern' => '   '])->assertSessionHasErrors('pattern');
        $post(['pattern' => str_repeat('a', 101)])->assertSessionHasErrors('pattern');
        $post(['amount_min' => '500', 'amount_max' => '100'])->assertSessionHasErrors('amount_min');
        $post(['amount_min' => 'abc'])->assertSessionHasErrors('amount_min');
        $post(['amount_max' => '-5'])->assertSessionHasErrors('amount_max');
        $post(['beneficiary' => 'user', 'beneficiary_user_id' => null])->assertSessionHasErrors('beneficiary_user_id');
        $post(['beneficiary' => 'user', 'beneficiary_user_id' => 999999])->assertSessionHasErrors('beneficiary_user_id');
        $post(['account_id' => 999999])->assertSessionHasErrors('account_id');
        $post(['category_id' => 999999])->assertSessionHasErrors('category_id');
        $post(['field' => 'bogus'])->assertSessionHasErrors('field');
        $this->assertSame(0, CategorizationRule::query()->count());

        // A user id is ignored unless the beneficiary is a user; a trimmed pattern and forint inputs are stored.
        $post([
            'pattern' => '  LIDL  ', 'account_id' => $account->id, 'direction' => 'debit', 'amount_min' => '1 234,5',
            'amount_max' => '10 000', 'beneficiary' => 'shared', 'beneficiary_user_id' => $user->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.rules.index'));

        $rule = CategorizationRule::query()->sole();
        $this->assertSame('LIDL', $rule->pattern);
        $this->assertSame(123450, $rule->amount_min_huf_minor);
        $this->assertSame(1000000, $rule->amount_max_huf_minor);
        $this->assertSame(RuleBeneficiary::Shared, $rule->beneficiary);
        $this->assertNull($rule->beneficiary_user_id);
        $this->assertSame($account->id, $rule->account_id);

        $post(['pattern' => 'COOP', 'beneficiary' => 'user', 'beneficiary_user_id' => $user->id])->assertSessionHasNoErrors();
        $second = CategorizationRule::query()->where('pattern', 'COOP')->sole();
        $this->assertSame($user->id, $second->beneficiary_user_id);
        $this->assertGreaterThan($rule->sort, $second->sort);
        $this->assertNull($second->amount_min_huf_minor);
    }

    public function test_saving_a_rule_recategorizes_and_reports_the_count(): void
    {
        $admin = $this->admin();
        $category = $this->expense();
        $account = Account::factory()->create(['user_id' => $admin->id]);
        $first = $this->uncategorizedItem($account, 'LIDL Budapest');
        $second = $this->uncategorizedItem($account, 'LIDL Szeged');
        $this->uncategorizedItem($account, 'Másik Bolt');

        $this->actingAs($admin)->post(route('admin.rules.store'), $this->payload($category))
            ->assertRedirect(route('admin.rules.index'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Szabály mentve, 2 tétel besorolva.']);

        foreach ([$first, $second] as $transaction) {
            $part = $transaction->parts()->sole();
            $this->assertSame($category->id, $part->category_id);
            $this->assertSame(CategorizedBy::Rule, $part->categorized_by);
        }

        $rule = CategorizationRule::query()->sole();
        $other = $this->expense('Egyéb');
        $this->actingAs($admin)->put(route('admin.rules.update', $rule), $this->payload($other))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Szabály mentve, 2 tétel besorolva.']);
        $this->assertSame($other->id, $first->parts()->sole()->category_id);
    }

    public function test_create_prefills_empty_for_an_item_without_text(): void
    {
        $admin = $this->admin();
        $account = Account::factory()->create(['user_id' => $admin->id]);
        $transaction = Transaction::factory()->forAccount($account)->create([
            'counterparty_name' => null, 'counterparty_key' => null, 'description' => null,
        ]);
        $prefill = fn () => $this->actingAs($admin)->get(route('admin.rules.create', ['from' => $transaction->public_id]));

        $prefill()->assertInertia(fn (Assert $page) => $page
            ->where('prefill.field', 'any')
            ->where('prefill.operator', 'empty')
            ->where('prefill.pattern', ''));

        $transaction->update(['description' => 'Kártyás vásárlás']);
        $prefill()->assertInertia(fn (Assert $page) => $page
            ->where('prefill.field', 'counterparty')
            ->where('prefill.operator', 'empty')
            ->where('prefill.pattern', ''));
    }

    public function test_create_prefills_from_a_transaction(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create();
        $category = $this->expense('Élelmiszer', DefaultBeneficiary::Payer);
        $account = Account::factory()->create(['user_id' => $admin->id]);
        $transaction = Transaction::factory()->forAccount($account)->create([
            'counterparty_name' => 'LIDL Budapest', 'counterparty_key' => 'LIDL',
        ]);
        $part = TransactionPart::factory()->create([
            'transaction_id' => $transaction->id, 'category_id' => $category->id, 'beneficiary_user_id' => null,
        ]);

        $prefill = fn (string $from) => $this->actingAs($admin)->get(route('admin.rules.create', ['from' => $from]));

        $prefill($transaction->public_id)->assertInertia(fn (Assert $page) => $page
            ->component('admin/rules/form')
            ->where('rule', null)
            ->where('prefill.field', 'counterparty')
            ->where('prefill.operator', 'contains')
            ->where('prefill.pattern', 'LIDL')
            ->where('prefill.category_id', $category->id)
            ->where('prefill.beneficiary', 'shared')
            ->where('prefill.beneficiary_user_id', null));

        $part->update(['beneficiary_user_id' => $admin->id]);
        $prefill($transaction->public_id)->assertInertia(fn (Assert $page) => $page->where('prefill.beneficiary', 'payer'));

        $part->update(['beneficiary_user_id' => $member->id]);
        $prefill($transaction->public_id)->assertInertia(fn (Assert $page) => $page
            ->where('prefill.beneficiary', 'user')
            ->where('prefill.beneficiary_user_id', $member->id));

        // The folded name stands in for an empty key.
        $transaction->update(['counterparty_key' => null, 'counterparty_name' => 'Kávézó Ősz']);
        $prefill($transaction->public_id)->assertInertia(fn (Assert $page) => $page->where('prefill.pattern', 'KAVEZO OSZ'));

        // Income, transfer or no category leaves the beneficiary to the category default.
        $income = Category::factory()->create(['type' => CategoryType::Income, 'default_beneficiary' => null]);
        $part->update(['category_id' => $income->id, 'beneficiary_user_id' => $member->id]);
        $prefill($transaction->public_id)->assertInertia(fn (Assert $page) => $page
            ->where('prefill.category_id', $income->id)->where('prefill.beneficiary', null));
        $part->update(['category_id' => null, 'beneficiary_user_id' => null]);
        $prefill($transaction->public_id)->assertInertia(fn (Assert $page) => $page
            ->where('prefill.category_id', null)->where('prefill.beneficiary', null));

        // A malformed or unknown value gives the empty form.
        foreach (['not-a-uuid', '2f1f8f6e-0000-4000-8000-000000000000'] as $bad) {
            $prefill($bad)->assertOk()->assertInertia(fn (Assert $page) => $page->where('prefill', null));
        }
        $this->actingAs($admin)->get(route('admin.rules.create'))
            ->assertInertia(fn (Assert $page) => $page->where('prefill', null));
    }

    public function test_a_rule_made_from_the_prefill_categorizes_its_siblings(): void
    {
        $admin = $this->admin();
        $category = $this->expense('Élelmiszer');
        $account = Account::factory()->create(['user_id' => $admin->id]);
        $item = function (?int $categoryId, ?CategorizedBy $by) use ($account): Transaction {
            $transaction = Transaction::factory()->forAccount($account)->create([
                'counterparty_name' => 'AUCHAN 0012 BUDAPEST ORS VEZER',
                'counterparty_key' => CounterpartyKey::from('AUCHAN 0012 BUDAPEST ORS VEZER', null),
                'amount_minor' => -450000,
                'amount_huf_minor' => -450000,
            ]);
            TransactionPart::factory()->create([
                'transaction_id' => $transaction->id, 'amount_huf_minor' => -450000, 'category_id' => $categoryId, 'categorized_by' => $by,
            ]);

            return $transaction;
        };
        $source = $item($category->id, CategorizedBy::Manual);
        $sibling = $item(null, null);

        $prefill = null;
        $this->actingAs($admin)->get(route('admin.rules.create', ['from' => $source->public_id]))
            ->assertInertia(function (Assert $page) use (&$prefill) {
                $prefill = $page->toArray()['props']['prefill'];
            });

        $this->actingAs($admin)->post(route('admin.rules.store'), $this->payload($category, [
            'field' => $prefill['field'],
            'operator' => $prefill['operator'],
            'pattern' => $prefill['pattern'],
            'beneficiary' => $prefill['beneficiary'],
            'beneficiary_user_id' => $prefill['beneficiary_user_id'],
        ]))->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Szabály mentve, 1 tétel besorolva.']);

        $part = $sibling->parts()->sole();
        $this->assertSame($category->id, $part->category_id);
        // Learning from the manual source would categorize it anyway; the rule itself must have matched.
        $this->assertSame(CategorizedBy::Rule, $part->categorized_by);
    }

    public function test_reorder_and_destroy_rerun_the_categorizer(): void
    {
        $admin = $this->admin();
        $first = $this->expense('Első');
        $second = $this->expense('Második');
        $account = Account::factory()->create(['user_id' => $admin->id]);
        $item = $this->uncategorizedItem($account, 'LIDL Budapest');
        $a = CategorizationRule::factory()->create(['sort' => 10, 'pattern' => 'LIDL', 'category_id' => $first->id]);
        $b = CategorizationRule::factory()->create(['sort' => 20, 'pattern' => 'LIDL', 'category_id' => $second->id]);

        $this->actingAs($admin)->put(route('admin.rules.update', $a), $this->payload($first))->assertSessionHasNoErrors();
        $this->assertSame($first->id, $item->parts()->sole()->category_id);

        $this->actingAs($admin)->put(route('admin.rules.order'), ['ids' => [$b->id, $a->id]])
            ->assertRedirect()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Sorrend mentve, 1 tétel besorolva.']);
        $this->assertSame(10, $b->fresh()->sort);
        $this->assertSame(20, $a->fresh()->sort);
        $this->assertSame($second->id, $item->parts()->sole()->category_id);

        $this->actingAs($admin)->delete(route('admin.rules.destroy', $b))
            ->assertRedirect(route('admin.rules.index'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Szabály törölve.']);
        $this->assertModelMissing($b);
        $this->assertSame($first->id, $item->parts()->sole()->category_id);

        $this->actingAs($admin)->delete(route('admin.rules.destroy', $a));
        $part = $item->parts()->sole();
        $this->assertNull($part->category_id);
        $this->assertNull($part->categorized_by);
    }

    public function test_edit_shows_the_rule_with_forint_inputs(): void
    {
        $admin = $this->admin();
        $rule = CategorizationRule::factory()->create(['amount_min_huf_minor' => 123450, 'amount_max_huf_minor' => 500000]);

        $this->actingAs($admin)->get(route('admin.rules.edit', $rule))->assertInertia(fn (Assert $page) => $page
            ->component('admin/rules/form')
            ->where('rule.amount_min', '1234,5')
            ->where('rule.amount_max', '5000')
            ->has('categories')->has('accounts')->has('users'));
    }

    public function test_edit_passes_sanitised_back(): void
    {
        $admin = $this->admin();
        $rule = CategorizationRule::factory()->create();

        $this->actingAs($admin)->get(route('admin.rules.edit', [$rule, 'back' => '/transactions?rule=3&month=all']))
            ->assertInertia(fn (Assert $page) => $page->where('back', '/transactions?rule=3&month=all'));
        $this->actingAs($admin)->get(route('admin.rules.edit', [$rule, 'back' => '//evil.example']))
            ->assertInertia(fn (Assert $page) => $page->where('back', null));
        $this->actingAs($admin)->get(route('admin.rules.edit', $rule))
            ->assertInertia(fn (Assert $page) => $page->where('back', null));
    }

    public function test_update_redirects_to_back(): void
    {
        $admin = $this->admin();
        $category = $this->expense();
        $rule = CategorizationRule::factory()->create(['category_id' => $category->id]);

        $this->actingAs($admin)
            ->put(route('admin.rules.update', $rule), $this->payload($category, ['back' => '/transactions?rule=3&month=all']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/transactions?rule=3&month=all');
        $this->actingAs($admin)
            ->put(route('admin.rules.update', $rule), $this->payload($category, ['back' => '/transactions']))
            ->assertRedirect('/transactions');
    }

    /** @return array<string, array{string}> */
    public static function unsafeBacks(): array
    {
        return [
            'protocol relative' => ['//evil.example'],
            'absolute url' => ['https://evil.example/transactions'],
            'longer path' => ['/transactionsX'],
            'other page' => ['/admin/rules'],
            'backslash' => ['/transactions\\evil'],
        ];
    }

    #[DataProvider('unsafeBacks')]
    public function test_update_ignores_unsafe_back(string $back): void
    {
        $admin = $this->admin();
        $category = $this->expense();
        $rule = CategorizationRule::factory()->create(['category_id' => $category->id]);

        $this->actingAs($admin)
            ->put(route('admin.rules.update', $rule), $this->payload($category, ['back' => $back]))
            ->assertRedirect(route('admin.rules.index'));
    }

    public function test_rules_index_rows_unchanged(): void
    {
        $admin = $this->admin();
        CategorizationRule::factory()->create();

        $this->actingAs($admin)->get(route('admin.rules.index'))->assertInertia(function (Assert $page) {
            $keys = array_keys($page->toArray()['props']['rules'][0]);
            sort($keys);
            $expected = ['id', 'field', 'operator', 'pattern', 'account_name', 'direction', 'amount_min_huf_minor',
                'amount_max_huf_minor', 'category_name', 'beneficiary', 'beneficiary_user_name', 'hides'];
            sort($expected);
            $this->assertSame($expected, $keys);
        });
    }

    public function test_reorder_moves_a_rule_from_the_bottom_to_any_place(): void
    {
        $admin = $this->admin();
        $rules = collect(range(1, 5))->map(fn (int $i) => CategorizationRule::factory()->create(['sort' => $i * 10]));
        $ids = $rules->pluck('id')->all();
        $moved = [$ids[0], $ids[1], $ids[4], $ids[2], $ids[3]];

        $this->actingAs($admin)->put(route('admin.rules.order'), ['ids' => $moved])->assertRedirect();

        $this->assertSame($moved, CategorizationRule::query()->orderBy('sort')->orderBy('id')->pluck('id')->all());
        $this->assertSame([10, 20, 30, 40, 50], CategorizationRule::query()->orderBy('sort')->pluck('sort')->all());
    }

    public function test_reorder_with_a_stale_list_changes_nothing(): void
    {
        $admin = $this->admin();
        $a = CategorizationRule::factory()->create(['sort' => 10]);
        $b = CategorizationRule::factory()->create(['sort' => 20]);
        $c = CategorizationRule::factory()->create(['sort' => 30]);
        $message = 'A szabályok listája közben megváltozott, frissítettem.';

        foreach ([[$b->id, $a->id], [$c->id, $b->id, $a->id, 999999], [$c->id, $c->id, $a->id], [$c->id, $b->id, 'x'], 'nope', []] as $ids) {
            $this->actingAs($admin)->put(route('admin.rules.order'), ['ids' => $ids])
                ->assertRedirect()
                ->assertInertiaFlash('toast', ['type' => 'error', 'message' => $message]);
        }

        $this->assertSame([10, 20, 30], [$a->fresh()->sort, $b->fresh()->sort, $c->fresh()->sort]);
    }

    public function test_saving_reordering_and_deleting_rules_check_thresholds(): void
    {
        $admin = $this->admin();
        $food = $this->expense();
        $a = CategorizationRule::factory()->create(['sort' => 10, 'category_id' => $food->id]);
        $b = CategorizationRule::factory()->create(['sort' => 20, 'category_id' => $food->id]);

        $this->armCrossedThreshold($admin);
        $this->actingAs($admin)->post(route('admin.rules.store'), $this->payload($food))->assertSessionHasNoErrors();
        $this->assertThresholdPushed($admin);

        $this->armCrossedThreshold($admin);
        $this->actingAs($admin)->put(route('admin.rules.update', $a), $this->payload($food))->assertSessionHasNoErrors();
        $this->assertThresholdPushed($admin);

        $this->armCrossedThreshold($admin);
        $this->actingAs($admin)->put(route('admin.rules.order'), ['ids' => [$b->id, $a->id, CategorizationRule::query()->orderByDesc('id')->value('id')]])->assertSessionHasNoErrors();
        $this->assertThresholdPushed($admin);

        $this->armCrossedThreshold($admin);
        $this->actingAs($admin)->delete(route('admin.rules.destroy', $b))->assertRedirect();
        $this->assertThresholdPushed($admin);
    }
}
