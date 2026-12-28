<?php

namespace Database\Seeders;

use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Starting categories from the spec. Safe to run repeatedly: rows are matched by name and parent, and
 * only `type`, `system_key` and `default_beneficiary` of an existing row are refreshed, so the admin's
 * renames, reordering and new categories survive.
 */
class CategorySeeder extends Seeder
{
    /**
     * @var list<array{name: string, beneficiary: DefaultBeneficiary, children?: list<string>}>
     */
    private const array EXPENSES = [
        ['name' => 'Élelmiszer', 'beneficiary' => DefaultBeneficiary::Shared],
        ['name' => 'Étterem, kávé, kiszállítás', 'beneficiary' => DefaultBeneficiary::Shared],
        ['name' => 'Rezsi', 'beneficiary' => DefaultBeneficiary::Shared, 'children' => ['Áram', 'Gáz', 'Víz', 'Közös költség', 'Internet és telefon']],
        ['name' => 'Lakhatás', 'beneficiary' => DefaultBeneficiary::Shared, 'children' => ['Lakáshitel', 'Lakásbiztosítás']],
        ['name' => 'Háztartási cikk', 'beneficiary' => DefaultBeneficiary::Shared],
        ['name' => 'Lakberendezés, karbantartás', 'beneficiary' => DefaultBeneficiary::Shared],
        ['name' => 'Autó, közlekedés', 'beneficiary' => DefaultBeneficiary::Shared, 'children' => ['Üzemanyag', 'Szerviz', 'Biztosítás', 'Autópálya', 'Parkolás', 'Bérlet']],
        ['name' => 'Ruházat', 'beneficiary' => DefaultBeneficiary::Payer],
        ['name' => 'Egészség, gyógyszer', 'beneficiary' => DefaultBeneficiary::Payer],
        ['name' => 'Szórakozás, előfizetések', 'beneficiary' => DefaultBeneficiary::Payer],
        ['name' => 'Ajándék', 'beneficiary' => DefaultBeneficiary::Payer],
        ['name' => 'Gyerek', 'beneficiary' => DefaultBeneficiary::Shared],
        ['name' => 'Utazás', 'beneficiary' => DefaultBeneficiary::Shared],
        ['name' => 'Adósságrendezés', 'beneficiary' => DefaultBeneficiary::Shared],
        ['name' => 'Készpénzfelvétel', 'beneficiary' => DefaultBeneficiary::Payer],
        ['name' => 'Egyéb', 'beneficiary' => DefaultBeneficiary::Payer],
    ];

    public function run(): void
    {
        $sort = 0;

        foreach (self::EXPENSES as $expense) {
            $parent = $this->upsert($expense['name'], null, CategoryType::Expense, $expense['beneficiary'], null, $sort += 10);

            $childSort = $sort;
            foreach ($expense['children'] ?? [] as $child) {
                $this->upsert($child, $parent, CategoryType::Expense, $expense['beneficiary'], null, ++$childSort);
            }
            $sort += 100;
        }

        $this->upsert('Bevétel', null, CategoryType::Income, null, 'income', $sort += 10);
        $this->upsert('Átvezetés', null, CategoryType::Transfer, null, 'transfer', $sort += 10);
    }

    private function upsert(
        string $name,
        ?Category $parent,
        CategoryType $type,
        ?DefaultBeneficiary $beneficiary,
        ?string $systemKey,
        int $sort,
    ): Category {
        $category = Category::query()->firstOrNew(['name' => $name, 'parent_id' => $parent?->id]);

        if (! $category->exists) {
            $category->sort = $sort;
        }

        $category->type = $type;
        $category->default_beneficiary = $beneficiary;
        $category->system_key = $systemKey;
        $category->save();

        return $category;
    }
}
