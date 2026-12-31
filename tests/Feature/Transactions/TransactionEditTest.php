<?php

namespace Tests\Feature\Transactions;

use App\Enums\CategorizedBy;
use App\Enums\CategoryType;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\ArmsThresholds;
use Tests\TestCase;

class TransactionEditTest extends TestCase
{
    use ArmsThresholds;
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
    }

    /**
     * @param  list<array{int, bool}>  $parts  [amount_huf_minor, is_hidden] per part, in sort order
     * @param  array<string, mixed>  $attributes
     */
    private function tx(User $owner, array $parts, array $attributes = []): Transaction
    {
        $total = array_sum(array_column($parts, 0));
        $account = Account::factory()->for($owner)->create();

        $tx = Transaction::factory()->forAccount($account)->create($attributes + [
            'amount_minor' => $total,
            'amount_huf_minor' => $total,
            'visible_to_member_at' => now()->subDay(),
        ]);

        foreach ($parts as $sort => [$amount, $hidden]) {
            TransactionPart::factory()->for($tx)->create(['amount_huf_minor' => $amount, 'is_hidden' => $hidden, 'sort' => $sort]);
        }

        return $tx;
    }

    private function category(CategoryType $type = CategoryType::Expense): Category
    {
        return Category::factory()->create(['type' => $type]);
    }

    public function test_admin_splits_a_transaction_into_two_manual_parts(): void
    {
        $tx = $this->tx($this->admin, [[-1000000, false]]);
        $food = $this->category();
        $fun = $this->category();

        $this->actingAs($this->admin)
            ->from(route('transactions.index'))
            ->put(route('transactions.parts.update', $tx), [
                'parts' => [
                    ['amount_huf_minor' => -600000, 'category_id' => $food->id, 'beneficiary_user_id' => null, 'is_hidden' => false],
                    ['amount_huf_minor' => -400000, 'category_id' => $fun->id, 'beneficiary_user_id' => $this->member->id, 'is_hidden' => false],
                ],
                'note' => 'Split bill',
            ])
            ->assertRedirect(route('transactions.index'))
            ->assertSessionHasNoErrors();

        $parts = $tx->parts()->orderBy('sort')->get();
        $this->assertCount(2, $parts);
        $this->assertSame([-600000, -400000], $parts->pluck('amount_huf_minor')->all());
        $this->assertSame([$food->id, $fun->id], $parts->pluck('category_id')->all());
        $this->assertSame([null, $this->member->id], $parts->pluck('beneficiary_user_id')->all());
        $this->assertSame([CategorizedBy::Manual, CategorizedBy::Manual], $parts->pluck('categorized_by')->all());
        $this->assertSame('Split bill', $tx->fresh()->note);
    }

    public function test_parts_must_add_up_and_keep_the_sign(): void
    {
        $tx = $this->tx($this->admin, [[-700000, false]]);
        $url = route('transactions.parts.update', $tx);
        $part = fn (int $amount) => ['amount_huf_minor' => $amount, 'category_id' => null, 'beneficiary_user_id' => null, 'is_hidden' => false];

        $this->actingAs($this->admin)->put($url, ['parts' => [$part(-100000), $part(-500000)]])
            ->assertSessionHasErrors(['parts' => 'A részek összege -7 000 Ft kell legyen.']);

        $sign = 'A rész nem lehet nulla, és az előjele egyezzen a tételével.';
        $this->actingAs($this->admin)->put($url, ['parts' => [$part(-1400000), $part(700000)]])
            ->assertSessionHasErrors(['parts' => $sign]);
        $this->actingAs($this->admin)->put($url, ['parts' => [$part(0), $part(-700000)]])
            ->assertSessionHasErrors(['parts' => $sign]);

        $this->actingAs($this->admin)->put($url, ['parts' => []])->assertSessionHasErrors('parts');
        $this->actingAs($this->admin)->put($url, ['parts' => array_fill(0, 11, $part(-100))])->assertSessionHasErrors('parts');

        $this->assertSame([-700000], $tx->parts()->pluck('amount_huf_minor')->all());
    }

    public function test_member_can_categorize_an_admin_item_she_sees(): void
    {
        $tx = $this->tx($this->admin, [[-250000, false]]);
        $category = $this->category();

        $this->actingAs($this->member)
            ->put(route('transactions.parts.update', $tx), [
                'parts' => [['amount_huf_minor' => -250000, 'category_id' => $category->id, 'beneficiary_user_id' => $this->member->id]],
                'note' => 'Mine now',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $part = $tx->parts()->sole();
        $this->assertSame($category->id, $part->category_id);
        $this->assertSame($this->member->id, $part->beneficiary_user_id);
        $this->assertSame(CategorizedBy::Manual, $part->categorized_by);
        $this->assertFalse($part->is_hidden);
        $this->assertSame('Mine now', $tx->fresh()->note);
    }

    public function test_member_split_keeps_hidden_parts_and_validates_against_visible_sum(): void
    {
        $tx = $this->tx($this->admin, [[-300000, true], [-700000, false]]);
        $hidden = $tx->parts()->where('is_hidden', true)->sole();
        $visible = $tx->parts()->where('is_hidden', false)->sole();
        $category = $this->category();
        $url = route('transactions.parts.update', $tx);
        $part = fn (int $amount) => ['amount_huf_minor' => $amount, 'category_id' => $category->id, 'beneficiary_user_id' => null];

        $response = $this->actingAs($this->member)->put($url, ['parts' => [$part(-500000), $part(-100000)]]);
        $response->assertSessionHasErrors('parts');
        $message = session('errors')->first('parts');
        $this->assertStringContainsString('7 000', $message);
        $this->assertStringNotContainsString('10 000', $message);
        $this->assertSame(-700000, $visible->fresh()->amount_huf_minor);

        $this->actingAs($this->member)
            ->put($url, ['parts' => [$part(-500000), $part(-200000)], 'note' => 'x'])
            ->assertSessionHasNoErrors();

        $after = $tx->parts()->orderBy('sort')->get();
        $this->assertCount(3, $after);
        $this->assertSame([-300000, -500000, -200000], $after->pluck('amount_huf_minor')->all());
        $this->assertSame([true, false, false], $after->pluck('is_hidden')->all());
        $first = $after->first();
        $this->assertSame($hidden->id, $first->id);
        $this->assertSame($hidden->sort, $first->sort);
        $this->assertNull($first->category_id);
        $this->assertNull($first->categorized_by);
        $this->assertSame(-1000000, $tx->fresh()->amount_huf_minor);
    }

    public function test_member_cannot_hide_and_admin_cannot_hide_member_items(): void
    {
        $adminTx = $this->tx($this->admin, [[-100000, false]]);
        $memberTx = $this->tx($this->member, [[-100000, false]]);
        $part = fn (bool $hidden) => ['parts' => [['amount_huf_minor' => -100000, 'category_id' => null, 'beneficiary_user_id' => null, 'is_hidden' => $hidden]]];

        // Her is_hidden input is ignored, not an error.
        $this->actingAs($this->member)->put(route('transactions.parts.update', $adminTx), $part(true))->assertSessionHasNoErrors();
        $this->assertFalse($adminTx->parts()->sole()->is_hidden);

        $this->actingAs($this->admin)->put(route('transactions.parts.update', $memberTx), $part(true))->assertSessionHasErrors('parts.0.is_hidden');
        $this->assertFalse($memberTx->parts()->sole()->is_hidden);

        $this->actingAs($this->admin)->put(route('transactions.parts.update', $adminTx), $part(true))->assertSessionHasNoErrors();
        $this->assertTrue($adminTx->parts()->sole()->is_hidden);
    }

    public function test_member_gets_404_for_hidden_or_delayed_items(): void
    {
        $hiddenTx = $this->tx($this->admin, [[-100, true]]);
        $delayed = $this->tx($this->admin, [[-100, false]], ['visible_to_member_at' => now()->addDay()]);
        $body = ['parts' => [['amount_huf_minor' => -100, 'category_id' => null, 'beneficiary_user_id' => null]]];

        $missing = $this->actingAs($this->member)->put(route('transactions.parts.update', Str::uuid()->toString()), $body);
        $missing->assertNotFound();

        foreach ([$hiddenTx, $delayed] as $tx) {
            $response = $this->actingAs($this->member)->put(route('transactions.parts.update', $tx), $body);
            $response->assertNotFound();
            $this->assertSame($missing->getContent(), $response->getContent());
        }

        $this->assertNull($hiddenTx->parts()->sole()->category_id);
    }

    public function test_manual_categorization_teaches_other_items_of_the_same_partner(): void
    {
        $first = $this->tx($this->admin, [[-100000, false]], ['counterparty_key' => 'KIS BOLT', 'booked_on' => '2027-01-02']);
        $second = $this->tx($this->admin, [[-200000, false]], ['counterparty_key' => 'KIS BOLT', 'booked_on' => '2027-01-03']);
        $category = $this->category();

        $this->actingAs($this->admin)->put(route('transactions.parts.update', $first), [
            'parts' => [['amount_huf_minor' => -100000, 'category_id' => $category->id, 'beneficiary_user_id' => null, 'is_hidden' => false]],
        ])->assertSessionHasNoErrors();

        $learned = $second->parts()->sole();
        $this->assertSame($category->id, $learned->category_id);
        $this->assertSame(CategorizedBy::Learned, $learned->categorized_by);
    }

    public function test_income_and_transfer_categories_store_no_beneficiary(): void
    {
        $tx = $this->tx($this->admin, [[500000, false]]);
        $income = $this->category(CategoryType::Income);

        $this->actingAs($this->admin)->put(route('transactions.parts.update', $tx), [
            'parts' => [['amount_huf_minor' => 500000, 'category_id' => $income->id, 'beneficiary_user_id' => $this->member->id, 'is_hidden' => false]],
        ])->assertSessionHasNoErrors();

        $this->assertNull($tx->parts()->sole()->beneficiary_user_id);
    }

    public function test_unknown_category_and_inactive_beneficiary_are_rejected(): void
    {
        $tx = $this->tx($this->admin, [[-100, false]]);
        $inactive = User::factory()->inactive()->create();
        $put = fn (array $part) => $this->actingAs($this->admin)->put(route('transactions.parts.update', $tx), [
            'parts' => [['amount_huf_minor' => -100, 'category_id' => null, 'beneficiary_user_id' => null, 'is_hidden' => false, ...$part]],
        ]);

        $put(['category_id' => 999999])->assertSessionHasErrors('parts.0.category_id');
        $put(['beneficiary_user_id' => $inactive->id])->assertSessionHasErrors('parts.0.beneficiary_user_id');
    }

    public function test_member_props_and_routes_use_public_ids_only(): void
    {
        $tx = $this->tx($this->admin, [[-100000, false]], ['booked_on' => '2027-01-05']);

        $this->assertTrue(Str::isUuid($tx->public_id));
        $this->assertStringContainsString($tx->public_id, route('transactions.parts.update', $tx));

        foreach ([$this->member, $this->admin] as $user) {
            $rows = $this->actingAs($user)->get(route('transactions.index', ['month' => '2027-01']))
                ->assertOk()->viewData('page')['props']['transactions']['data'];
            $this->assertCount(1, $rows);
            $this->assertArrayNotHasKey('id', $rows[0]);
            $this->assertSame($tx->public_id, $rows[0]['public_id']);
        }
    }

    public function test_malformed_public_id_is_404(): void
    {
        $body = ['parts' => [['amount_huf_minor' => -100, 'category_id' => null, 'beneficiary_user_id' => null]]];

        foreach (['123', 'not-a-uuid'] as $id) {
            $this->actingAs($this->admin)->put('/transactions/'.$id.'/parts', $body)->assertNotFound();
            $this->actingAs($this->admin)->patch('/transactions/'.$id.'/hidden', ['hidden' => true])->assertNotFound();
        }
    }

    public function test_zero_amount_transaction_can_be_categorized_but_not_split(): void
    {
        $tx = $this->tx($this->admin, [[0, false]]);
        $category = $this->category();
        $url = route('transactions.parts.update', $tx);
        $part = fn (int $amount) => ['amount_huf_minor' => $amount, 'category_id' => $category->id, 'beneficiary_user_id' => null, 'is_hidden' => false];
        $message = 'Nulla összegű tétel csak egy részből állhat, nulla összeggel.';

        $this->actingAs($this->admin)->put($url, ['parts' => [$part(0), $part(0)]])->assertSessionHasErrors(['parts' => $message]);
        $this->actingAs($this->admin)->put($url, ['parts' => [$part(-100)]])->assertSessionHasErrors(['parts' => $message]);

        $this->actingAs($this->admin)->put($url, ['parts' => [$part(0)]])->assertSessionHasNoErrors();
        $saved = $tx->parts()->sole();
        $this->assertSame($category->id, $saved->category_id);
        $this->assertSame(CategorizedBy::Manual, $saved->categorized_by);
    }

    public function test_validation_messages_use_hungarian_field_names(): void
    {
        $tx = $this->tx($this->admin, [[-100, false]]);

        $this->actingAs($this->admin)->put(route('transactions.parts.update', $tx), [
            'parts' => [['amount_huf_minor' => -100, 'category_id' => 999999, 'beneficiary_user_id' => null, 'is_hidden' => false]],
        ])->assertSessionHasErrors('parts.0.category_id');

        $message = session('errors')->first('parts.0.category_id');
        $this->assertStringContainsString('kategória', $message);
        $this->assertStringNotContainsString('category', $message);
    }

    public function test_saving_parts_and_hiding_check_thresholds(): void
    {
        $tx = $this->tx($this->admin, [[-100000, false]]);

        $this->armCrossedThreshold($this->admin);
        $this->actingAs($this->admin)->put(route('transactions.parts.update', $tx), [
            'parts' => [['amount_huf_minor' => -100000, 'category_id' => null, 'beneficiary_user_id' => null, 'is_hidden' => false]],
        ])->assertSessionHasNoErrors();
        $this->assertThresholdPushed($this->admin);

        $this->armCrossedThreshold($this->admin);
        $this->actingAs($this->admin)->patch(route('transactions.hide', $tx), ['hidden' => true])->assertRedirect();
        $this->assertThresholdPushed($this->admin);
    }
}
