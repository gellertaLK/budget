<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Moves an item one place up or down among its siblings, which are ordered by `sort`, then `id`. */
class SortOrder
{
    public const int STEP = 10;

    /**
     * Swaps the item's `sort` with its neighbour's. When the two tie there is nothing to swap, so the whole
     * level is numbered in its new order. Does nothing at either end.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $siblings  every item of the level, the moved one included
     * @param  'up'|'down'  $direction
     */
    public static function move(Builder $siblings, Model $item, string $direction): void
    {
        DB::transaction(function () use ($siblings, $item, $direction) {
            $level = $siblings->orderBy('sort')->orderBy('id')->lockForUpdate()->get()->values();

            $from = $level->search(fn (Model $sibling) => $sibling->is($item));
            $to = $direction === 'up' ? $from - 1 : $from + 1;

            if ($from === false || ! isset($level[$to])) {
                return;
            }

            [$a, $b] = [$level[$from], $level[$to]];

            [$sortA, $sortB] = [$a->getAttribute('sort'), $b->getAttribute('sort')];

            if ($sortA === $sortB) {
                $order = $level->all();
                [$order[$from], $order[$to]] = [$b, $a];
                foreach ($order as $position => $sibling) {
                    $sibling->update(['sort' => ($position + 1) * self::STEP]);
                }

                return;
            }

            $a->update(['sort' => $sortB]);
            $b->update(['sort' => $sortA]);
        });
    }
}
