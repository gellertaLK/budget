<?php

namespace Tests\Feature\Seeders;

use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategorySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_the_spec_categories_once(): void
    {
        $this->artisan('budget:seed-categories')->assertSuccessful();
        $count = Category::count();
        $this->artisan('budget:seed-categories')->assertSuccessful();

        $this->assertGreaterThan(20, $count);
        $this->assertSame($count, Category::count());
        $this->assertSame('Lakhatás', Category::where('name', 'Lakáshitel')->firstOrFail()->parent->name);
        $this->assertSame(CategoryType::Transfer, Category::system('transfer')->type);
        $this->assertSame(CategoryType::Income, Category::system('income')->type);
        $this->assertSame(DefaultBeneficiary::Shared, Category::where('name', 'Élelmiszer')->firstOrFail()->default_beneficiary);
        $this->assertSame(DefaultBeneficiary::Payer, Category::where('name', 'Ruházat')->firstOrFail()->default_beneficiary);
        $this->assertSame(DefaultBeneficiary::Shared, Category::where('name', 'Áram')->firstOrFail()->default_beneficiary);
    }

    public function test_rerun_keeps_user_edits(): void
    {
        $this->artisan('budget:seed-categories')->assertSuccessful();
        Category::where('name', 'Ruházat')->update(['sort' => 999]);
        $this->artisan('budget:seed-categories')->assertSuccessful();

        $this->assertSame(999, Category::where('name', 'Ruházat')->firstOrFail()->sort);
    }
}
