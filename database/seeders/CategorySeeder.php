<?php

namespace Database\Seeders;

use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Starting categories from the spec. Safe to run on every container start.
 *
 * Every run makes sure the two system rows exist (Bevétel/`income`, Átvezetés/`transfer`), matched by
 * `system_key` and created only when missing; an existing system row is never touched, so renaming it is safe.
 * The starting list is seeded only on a fresh database, while no non-system category exists. After that the
 * categories belong to the admin: renamed, edited, moved or deleted rows are never recreated or reset.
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

        if (! Category::query()->whereNull('system_key')->exists()) {
            foreach (self::EXPENSES as $expense) {
                $parent = $this->create($expense['name'], null, CategoryType::Expense, $expense['beneficiary'], null, $sort += 10);

                $childSort = $sort;
                foreach ($expense['children'] ?? [] as $child) {
                    $this->create($child, $parent, CategoryType::Expense, $expense['beneficiary'], null, ++$childSort);
                }
                $sort += 100;
            }
        } else {
            $sort = 1900;
        }

        $this->ensureSystem('income', 'Bevétel', CategoryType::Income, $sort + 10);
        $this->ensureSystem('transfer', 'Átvezetés', CategoryType::Transfer, $sort + 20);
    }

    private function ensureSystem(string $key, string $name, CategoryType $type, int $sort): void
    {
        if (! Category::query()->where('system_key', $key)->exists()) {
            $this->create($name, null, $type, null, $key, $sort);
        }
    }

    private function create(
        string $name,
        ?Category $parent,
        CategoryType $type,
        ?DefaultBeneficiary $beneficiary,
        ?string $systemKey,
        int $sort,
    ): Category {
        return Category::query()->create([
            'name' => $name,
            'parent_id' => $parent?->id,
            'type' => $type,
            'default_beneficiary' => $beneficiary,
            'system_key' => $systemKey,
            'sort' => $sort,
        ]);
    }
}
