<?php

namespace Tests\Feature\Admin;

use App\Enums\CategorizedBy;
use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Enums\ThresholdScope;
use App\Models\Account;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\SpendingThreshold;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Support\CategoryTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ArmsThresholds;
use Tests\TestCase;

class CategoryAdminTest extends TestCase
{
    use ArmsThresholds;
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function expense(string $name, ?Category $parent = null, int $sort = 10): Category
    {
        return Category::factory()->create([
            'name' => $name,
            'parent_id' => $parent?->id,
            'type' => CategoryType::Expense,
            'default_beneficiary' => DefaultBeneficiary::Shared,
            'sort' => $sort,
        ]);
    }

    private function system(string $key, string $name, CategoryType $type): Category
    {
        return Category::factory()->create([
            'name' => $name,
            'type' => $type,
            'default_beneficiary' => null,
            'system_key' => $key,
            'sort' => 900,
        ]);
    }

    private function usePart(Category $category, array $part = []): TransactionPart
    {
        return TransactionPart::factory()->create([
            'transaction_id' => Transaction::factory()->create()->id,
            'category_id' => $category->id,
            ...$part,
        ]);
    }

    public function test_admin_sees_the_tree_and_member_gets_403(): void
    {
        $food = $this->expense('Élelmiszer', sort: 10);
        $this->expense('Pékség', $food, 11);
        $this->usePart($food);
        $this->usePart($food);

        $this->actingAs($this->admin())->get(route('admin.categories.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/index')
                ->has('categories', 1)
                ->where('categories.0.name', 'Élelmiszer')
                ->where('categories.0.parts_count', 2)
                ->where('categories.0.children.0.name', 'Pékség')
                ->where('categories.0.children.0.parts_count', 0));

        $this->actingAs(User::factory()->create())->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('admin.categories.store'), ['name' => 'X'])->assertForbidden();
    }

    public function test_admin_creates_a_subcategory_that_inherits_the_parent_type(): void
    {
        $food = $this->expense('Élelmiszer');

        $this->actingAs($this->admin())->post(route('admin.categories.store'), [
            'name' => 'Pékség',
            'parent_id' => $food->id,
            'type' => 'income',
            'default_beneficiary' => 'payer',
        ])->assertRedirect(route('admin.categories.index'));

        $child = Category::query()->where('name', 'Pékség')->firstOrFail();
        $this->assertSame(CategoryType::Expense, $child->type);
        $this->assertSame($food->id, $child->parent_id);
        $this->assertSame(DefaultBeneficiary::Payer, $child->default_beneficiary);
    }

    public function test_only_two_levels(): void
    {
        $food = $this->expense('Élelmiszer');
        $child = $this->expense('Pékség', $food);
        $other = $this->expense('Egyéb');
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'Kenyér', 'parent_id' => $child->id, 'default_beneficiary' => 'shared',
        ])->assertSessionHasErrors('parent_id');

        $this->actingAs($admin)->put(route('admin.categories.update', $food), [
            'name' => 'Élelmiszer', 'parent_id' => $other->id, 'type' => 'expense', 'default_beneficiary' => 'shared',
        ])->assertSessionHasErrors('parent_id');

        $this->assertNull($food->fresh()->parent_id);
    }

    public function test_expense_needs_a_default_beneficiary_and_others_have_none(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.categories.store'), ['name' => 'Új', 'type' => 'expense'])
            ->assertSessionHasErrors('default_beneficiary');

        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'Fizetés', 'type' => 'income', 'default_beneficiary' => 'shared',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'Belső', 'type' => 'transfer', 'default_beneficiary' => 'payer',
        ])->assertSessionHasNoErrors();

        $this->assertNull(Category::query()->where('name', 'Fizetés')->firstOrFail()->default_beneficiary);
        $this->assertNull(Category::query()->where('name', 'Belső')->firstOrFail()->default_beneficiary);
    }

    public function test_name_is_unique_among_siblings(): void
    {
        $food = $this->expense('Élelmiszer');
        $this->expense('Pékség', $food);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => '  élelmiszer ', 'type' => 'expense', 'default_beneficiary' => 'shared',
        ])->assertSessionHasErrors('name');

        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'PÉKSÉG', 'parent_id' => $food->id, 'default_beneficiary' => 'shared',
        ])->assertSessionHasErrors('name');

        // The same name under another parent, and renaming a category to its own name, are fine.
        $other = $this->expense('Egyéb');
        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'Pékség', 'parent_id' => $other->id, 'default_beneficiary' => 'shared',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('admin.categories.update', $food), [
            'name' => 'Élelmiszer', 'type' => 'expense', 'default_beneficiary' => 'payer',
        ])->assertSessionHasNoErrors();
    }

    public function test_changing_a_parent_type_changes_its_children(): void
    {
        $food = $this->expense('Élelmiszer');
        $child = $this->expense('Pékség', $food);

        $this->actingAs($this->admin())->put(route('admin.categories.update', $food), [
            'name' => 'Élelmiszer', 'type' => 'income',
        ])->assertSessionHasNoErrors();

        $this->assertSame(CategoryType::Income, $food->fresh()->type);
        $this->assertNull($food->fresh()->default_beneficiary);
        $this->assertSame(CategoryType::Income, $child->fresh()->type);
        $this->assertNull($child->fresh()->default_beneficiary);
    }

    public function test_system_categories_keep_type_and_place_and_cannot_be_deleted(): void
    {
        $income = $this->system('income', 'Bevétel', CategoryType::Income);
        $transfer = $this->system('transfer', 'Átvezetés', CategoryType::Transfer);
        $food = $this->expense('Élelmiszer');
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.categories.update', $income), [
            'name' => 'Jövedelem', 'type' => 'income',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Jövedelem', $income->fresh()->name);

        $this->actingAs($admin)->put(route('admin.categories.update', $transfer), [
            'name' => 'Átvezetés', 'type' => 'expense', 'default_beneficiary' => 'shared',
        ])->assertSessionHasErrors('type');

        $this->actingAs($admin)->put(route('admin.categories.update', $transfer), [
            'name' => 'Átvezetés', 'parent_id' => $food->id, 'default_beneficiary' => 'shared',
        ])->assertSessionHasErrors('parent_id');

        $this->assertSame(CategoryType::Transfer, $transfer->fresh()->type);
        $this->assertNull($transfer->fresh()->parent_id);

        $this->actingAs($admin)->delete(route('admin.categories.destroy', $transfer))
            ->assertSessionHasErrors('category');
        $this->assertModelExists($transfer);
    }

    public function test_a_category_with_children_cannot_be_deleted(): void
    {
        $food = $this->expense('Élelmiszer');
        $this->expense('Pékség', $food);

        $this->actingAs($this->admin())->delete(route('admin.categories.destroy', $food))
            ->assertSessionHasErrors(['category' => 'Előbb az alkategóriáit helyezd át vagy töröld.']);

        $this->assertModelExists($food);
    }

    public function test_a_used_category_needs_a_target_to_be_deleted(): void
    {
        $used = $this->expense('Használt');
        $unused = $this->expense('Üres', sort: 20);
        $this->usePart($used);
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('admin.categories.destroy', $used))
            ->assertSessionHasErrors(['move_to' => 'Használatban van: válaszd ki, hová kerüljenek a tételei.']);
        $this->assertModelExists($used);

        $this->actingAs($admin)->delete(route('admin.categories.destroy', $unused))
            ->assertRedirect(route('admin.categories.index'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kategória törölve.']);
        $this->assertModelMissing($unused);
    }

    public function test_delete_target_must_be_another_category_of_the_same_type(): void
    {
        $used = $this->expense('Használt');
        $this->usePart($used);
        $income = $this->system('income', 'Bevétel', CategoryType::Income);
        $admin = $this->admin();
        $message = 'Ugyanilyen típusú, másik kategóriát válassz.';

        foreach ([$used->id, 999999, $income->id] as $target) {
            $this->actingAs($admin)->delete(route('admin.categories.destroy', $used), ['move_to' => $target])
                ->assertSessionHasErrors(['move_to' => $message]);
        }
        $this->assertModelExists($used);

        // A child or a parent of the same type is accepted.
        $parent = $this->expense('Szülő', sort: 20);
        $child = $this->expense('Gyerek', $parent);
        $this->actingAs($admin)->delete(route('admin.categories.destroy', $used), ['move_to' => $child->id])
            ->assertSessionHasNoErrors();
        $this->assertModelMissing($used);

        $second = $this->expense('Második', sort: 30);
        $this->usePart($second);
        $this->actingAs($admin)->delete(route('admin.categories.destroy', $second), ['move_to' => $parent->id])
            ->assertSessionHasNoErrors();
        $this->assertModelMissing($second);
    }

    public function test_deleting_moves_every_part_to_the_target(): void
    {
        $doomed = $this->expense('Törlendő');
        $target = $this->expense('Megtartott', sort: 20);
        $member = User::factory()->create();

        $hidden = $this->usePart($doomed, ['is_hidden' => true, 'amount_huf_minor' => -1200]);
        $manual = $this->usePart($doomed, [
            'beneficiary_user_id' => $member->id,
            'categorized_by' => CategorizedBy::Manual,
            'amount_huf_minor' => -3400,
        ]);
        $split = Transaction::factory()->create();
        $splitPart = TransactionPart::factory()->create([
            'transaction_id' => $split->id, 'category_id' => $doomed->id, 'amount_huf_minor' => -500, 'sort' => 0,
        ]);
        $otherPart = TransactionPart::factory()->create([
            'transaction_id' => $split->id, 'category_id' => $target->id, 'amount_huf_minor' => -700, 'sort' => 1,
        ]);
        $before = TransactionPart::query()->orderBy('id')->get()->keyBy('id');

        $this->actingAs($this->admin())->delete(route('admin.categories.destroy', $doomed), ['move_to' => $target->id])
            ->assertRedirect(route('admin.categories.index'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Törölve, 3 tétel áthelyezve ide: Megtartott.']);

        $this->assertModelMissing($doomed);
        foreach ([$hidden, $manual, $splitPart, $otherPart] as $part) {
            $after = $part->fresh();
            $this->assertSame($target->id, $after->category_id);
            $this->assertSame($before[$part->id]->is_hidden, $after->is_hidden);
            $this->assertSame($before[$part->id]->beneficiary_user_id, $after->beneficiary_user_id);
            $this->assertSame($before[$part->id]->categorized_by, $after->categorized_by);
            $this->assertSame($before[$part->id]->amount_huf_minor, $after->amount_huf_minor);
        }
    }

    public function test_deleting_moves_rules_to_the_target_and_recategorizes(): void
    {
        $doomed = Category::factory()->create([
            'name' => 'Törlendő', 'type' => CategoryType::Expense, 'default_beneficiary' => DefaultBeneficiary::Payer, 'sort' => 10,
        ]);
        $target = $this->expense('Megtartott', sort: 20);
        $owner = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $owner->id]);
        $rule = CategorizationRule::factory()->create([
            'category_id' => $doomed->id, 'pattern' => 'kis bolt', 'beneficiary' => null, 'sort' => 30,
        ]);
        $byRule = $this->usePart($doomed, [
            'transaction_id' => Transaction::factory()->forAccount($account)->create(['counterparty_name' => 'Kis Bolt'])->id,
            'beneficiary_user_id' => $owner->id,
            'categorized_by' => CategorizedBy::Rule,
        ]);
        $manual = $this->usePart($doomed, [
            'transaction_id' => Transaction::factory()->forAccount($account)->create(['counterparty_name' => 'Kis Bolt'])->id,
            'beneficiary_user_id' => $owner->id,
            'categorized_by' => CategorizedBy::Manual,
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.categories.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('categories.0.parts_count', 2)
                ->where('categories.0.rules_count', 1)
                ->where('categories.1.rules_count', 0));

        $this->actingAs($admin)->delete(route('admin.categories.destroy', $doomed), ['move_to' => $target->id])
            ->assertRedirect(route('admin.categories.index'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Törölve, 2 tétel áthelyezve ide: Megtartott.']);

        $this->assertModelMissing($doomed);
        $this->assertSame($target->id, $rule->fresh()->category_id);
        $this->assertSame(30, $rule->fresh()->sort);

        $byRule->refresh();
        $this->assertSame($target->id, $byRule->category_id);
        $this->assertNull($byRule->beneficiary_user_id);
        $this->assertSame(CategorizedBy::Rule, $byRule->categorized_by);

        $manual->refresh();
        $this->assertSame($target->id, $manual->category_id);
        $this->assertSame($owner->id, $manual->beneficiary_user_id);
        $this->assertSame(CategorizedBy::Manual, $manual->categorized_by);

        // A category used only by a rule also needs a target.
        $ruleOnly = $this->expense('Csak szabály', sort: 40);
        $other = CategorizationRule::factory()->create(['category_id' => $ruleOnly->id]);

        $this->actingAs($admin)->delete(route('admin.categories.destroy', $ruleOnly))
            ->assertSessionHasErrors(['move_to' => 'Használatban van: válaszd ki, hová kerüljenek a tételei.']);
        $this->assertModelExists($ruleOnly);

        $this->actingAs($admin)->delete(route('admin.categories.destroy', $ruleOnly), ['move_to' => $target->id])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kategória törölve.']);
        $this->assertModelMissing($ruleOnly);
        $this->assertSame($target->id, $other->fresh()->category_id);
    }

    public function test_move_swaps_sort_with_the_neighbour(): void
    {
        $a = $this->expense('A', sort: 10);
        $b = $this->expense('B', sort: 20);
        $child = $this->expense('Gyerek', $a, 11);
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.categories.move', $a), ['direction' => 'up'])
            ->assertRedirect();
        $this->assertSame(10, $a->fresh()->sort);
        $this->assertSame(20, $b->fresh()->sort);

        $this->actingAs($admin)->patch(route('admin.categories.move', $a), ['direction' => 'down']);
        $this->assertSame(20, $a->fresh()->sort);
        $this->assertSame(10, $b->fresh()->sort);
        $this->assertSame(11, $child->fresh()->sort);

        $this->actingAs($admin)->patch(route('admin.categories.move', $a), ['direction' => 'down']);
        $this->assertSame(20, $a->fresh()->sort);

        $this->actingAs($admin)->patch(route('admin.categories.move', $a), ['direction' => 'sideways'])
            ->assertSessionHasErrors('direction');
    }

    public function test_options_lists_parents_and_children_by_sort_with_default_beneficiary(): void
    {
        $second = $this->expense('Második', sort: 20);
        $first = $this->expense('Első', sort: 10);
        $child = $this->expense('Gyerek', $first, 11);
        $income = $this->system('income', 'Bevétel', CategoryType::Income);

        $this->assertSame([
            ['id' => $first->id, 'name' => 'Első', 'type' => 'expense', 'default_beneficiary' => 'shared', 'children' => [
                ['id' => $child->id, 'name' => 'Gyerek', 'type' => 'expense', 'default_beneficiary' => 'shared'],
            ]],
            ['id' => $second->id, 'name' => 'Második', 'type' => 'expense', 'default_beneficiary' => 'shared', 'children' => []],
            ['id' => $income->id, 'name' => 'Bevétel', 'type' => 'income', 'default_beneficiary' => null, 'children' => []],
        ], CategoryTree::options());
    }

    private function limit(User $user, Category $category, ThresholdScope $scope = ThresholdScope::Household): SpendingThreshold
    {
        return SpendingThreshold::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id, 'scope' => $scope, 'amount_huf_minor' => 10000000,
        ]);
    }

    public function test_deleting_a_category_moves_its_thresholds_to_the_replacements_main_category(): void
    {
        $doomed = $this->expense('Törlendő', sort: 10);
        $target = $this->expense('Megtartott', sort: 20);
        $child = $this->expense('Alkategória', $target, 21);
        $user = User::factory()->create();
        $threshold = $this->limit($user, $doomed);

        $this->actingAs($this->admin())->delete(route('admin.categories.destroy', $doomed), ['move_to' => $child->id])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertSame($target->id, $threshold->fresh()->category_id);
    }

    public function test_a_colliding_moved_threshold_is_dropped_with_its_notifications(): void
    {
        $doomed = $this->expense('Törlendő', sort: 10);
        $target = $this->expense('Megtartott', sort: 20);
        $user = User::factory()->create();
        $moved = $this->limit($user, $doomed);
        $existing = $this->limit($user, $target);
        $otherScope = $this->limit($user, $doomed, ThresholdScope::Mine);
        foreach ([$moved, $existing] as $threshold) {
            DB::table('threshold_notifications')->insert([
                'spending_threshold_id' => $threshold->id, 'month' => '2027-01', 'kind' => 'warning', 'created_at' => now(),
            ]);
        }

        $this->actingAs($this->admin())->delete(route('admin.categories.destroy', $doomed), ['move_to' => $target->id])
            ->assertRedirect();

        $this->assertModelMissing($moved);
        $this->assertDatabaseMissing('threshold_notifications', ['spending_threshold_id' => $moved->id]);
        $this->assertDatabaseHas('threshold_notifications', ['spending_threshold_id' => $existing->id]);
        $this->assertSame($target->id, $existing->fresh()->category_id);
        $this->assertSame($target->id, $otherScope->fresh()->category_id);
    }

    public function test_reparenting_a_childless_main_category_moves_its_thresholds_to_the_new_parent(): void
    {
        $parent = $this->expense('Új szülő', sort: 10);
        $main = $this->expense('Áthelyezett', sort: 20);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $moved = $this->limit($user, $main);
        $colliding = $this->limit($user, $main, ThresholdScope::Mine);
        $existing = $this->limit($user, $parent, ThresholdScope::Mine);
        $othersMoved = $this->limit($other, $main);

        $this->actingAs($this->admin())->put(route('admin.categories.update', $main), [
            'name' => 'Áthelyezett', 'parent_id' => $parent->id, 'default_beneficiary' => 'shared',
        ])->assertRedirect();

        $this->assertSame($parent->id, $moved->fresh()->category_id);
        $this->assertSame($parent->id, $othersMoved->fresh()->category_id);
        $this->assertModelMissing($colliding);
        $this->assertModelExists($existing);
    }

    public function test_deleting_and_updating_a_category_check_thresholds(): void
    {
        $admin = $this->admin();
        $unused = $this->expense('Üres', sort: 20);

        $this->armCrossedThreshold($admin);
        $this->actingAs($admin)->delete(route('admin.categories.destroy', $unused))->assertRedirect();
        $this->assertThresholdPushed($admin);

        $other = $this->expense('Másik', sort: 30);
        $this->armCrossedThreshold($admin);
        $this->actingAs($admin)->put(route('admin.categories.update', $other), [
            'name' => 'Másik új', 'parent_id' => null, 'type' => 'expense', 'default_beneficiary' => 'shared',
        ])->assertSessionHasNoErrors();
        $this->assertThresholdPushed($admin);
    }
}
