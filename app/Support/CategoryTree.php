<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Support\Collection;

class CategoryTree
{
    /**
     * Top-level categories by `sort`, each with its children by `sort`: the shape every category picker takes.
     *
     * @return list<array{id: int, name: string, type: string, default_beneficiary: string|null, children: list<array{id: int, name: string, type: string, default_beneficiary: string|null}>}>
     */
    public static function options(): array
    {
        $grouped = Category::query()->orderBy('sort')->orderBy('id')->get()->groupBy(fn (Category $c) => $c->parent_id ?? 0);

        $tree = [];
        foreach ($grouped->get(0, new Collection) as $parent) {
            $children = [];
            foreach ($grouped->get($parent->id, new Collection) as $child) {
                $children[] = self::option($child);
            }

            $tree[] = [...self::option($parent), 'children' => $children];
        }

        return $tree;
    }

    /**
     * Whether anything (a part or a rule) points at the category, so deleting it needs a target to move that to.
     */
    public static function isUsed(Category $category): bool
    {
        return $category->parts()->exists() || $category->rules()->exists();
    }

    /**
     * @return array{id: int, name: string, type: string, default_beneficiary: string|null}
     */
    private static function option(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'type' => $category->type->value,
            'default_beneficiary' => $category->default_beneficiary?->value,
        ];
    }
}
