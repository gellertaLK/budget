<?php

namespace App\Http\Requests\Admin;

use App\Enums\CategoryType;
use App\Enums\DefaultBeneficiary;
use App\Models\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CategoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'type' => ['nullable', Rule::enum(CategoryType::class)],
            'default_beneficiary' => ['nullable', Rule::enum(DefaultBeneficiary::class)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $category = $this->category();
            $parent = $this->parentCategory();
            $isSystem = $category?->system_key !== null;

            if ($parent !== null) {
                if ($isSystem) {
                    $validator->errors()->add('parent_id', 'A rendszerkategória nem helyezhető át.');
                } elseif ($parent->parent_id !== null || $parent->system_key !== null || $parent->is($category)) {
                    $validator->errors()->add('parent_id', 'Csak két szint lehet: főkategória nem lehet alkategória alatt.');
                } elseif ($category?->children()->exists()) {
                    $validator->errors()->add('parent_id', 'Az alkategóriás kategória nem kerülhet más alá.');
                }
            }

            if ($parent === null && $this->resolvedType() === null) {
                $validator->errors()->add('type', 'Válassz típust.');
            }

            if ($isSystem && $this->filled('type') && $this->input('type') !== $category->type->value) {
                $validator->errors()->add('type', 'A rendszerkategória típusa nem módosítható.');
            }

            if ($this->resolvedType() === CategoryType::Expense && ! $this->filled('default_beneficiary')) {
                $validator->errors()->add('default_beneficiary', 'Válaszd ki, kire megy alapból.');
            }

            if ($this->nameTaken($category)) {
                $validator->errors()->add('name', 'Ilyen nevű kategória már van ezen a szinten.');
            }
        }];
    }

    /**
     * The values to store: the type follows the parent, and only expenses carry a default beneficiary.
     *
     * @return array{name: string, parent_id: int|null, type: CategoryType, default_beneficiary: DefaultBeneficiary|null}
     */
    public function categoryAttributes(): array
    {
        $type = $this->resolvedType();
        assert($type !== null);

        return [
            'name' => $this->string('name')->toString(),
            'parent_id' => $this->parentCategory()?->id,
            'type' => $type,
            'default_beneficiary' => $type === CategoryType::Expense
                ? DefaultBeneficiary::from($this->string('default_beneficiary')->toString())
                : null,
        ];
    }

    private function category(): ?Category
    {
        $category = $this->route('category');

        return $category instanceof Category ? $category : null;
    }

    private function parentCategory(): ?Category
    {
        return $this->filled('parent_id') ? Category::query()->find($this->integer('parent_id')) : null;
    }

    private function resolvedType(): ?CategoryType
    {
        $category = $this->category();

        if ($category?->system_key !== null) {
            return $category->type;
        }

        $parent = $this->parentCategory();

        return $parent ? $parent->type : CategoryType::tryFrom($this->string('type')->toString());
    }

    private function nameTaken(?Category $category): bool
    {
        $name = mb_strtolower($this->string('name')->toString());
        $parentId = $this->parentCategory()?->id;

        return Category::query()
            ->where('parent_id', $parentId)
            ->when($category, fn ($query) => $query->whereKeyNot($category->id))
            ->pluck('name')
            ->contains(fn (string $existing) => mb_strtolower(trim($existing)) === $name);
    }
}
