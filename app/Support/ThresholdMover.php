<?php

namespace App\Support;

use App\Models\SpendingThreshold;

final class ThresholdMover
{
    /**
     * Move every user's thresholds from one category to another. Where the user already has a
     * threshold with the same scope on the destination, the moved one is dropped (with its
     * sent-notification markers) and the existing one stays. Call inside the caller's transaction.
     */
    public static function move(int $fromCategoryId, int $toCategoryId): void
    {
        if ($fromCategoryId === $toCategoryId) {
            return;
        }

        $existing = SpendingThreshold::query()->where('category_id', $toCategoryId)->get()
            ->map(fn (SpendingThreshold $t) => $t->user_id.'|'.$t->scope->value)->flip();

        foreach (SpendingThreshold::query()->where('category_id', $fromCategoryId)->get() as $threshold) {
            if ($existing->has($threshold->user_id.'|'.$threshold->scope->value)) {
                $threshold->delete();
            } else {
                $threshold->update(['category_id' => $toCategoryId]);
            }
        }
    }
}
