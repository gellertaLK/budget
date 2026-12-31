<?php

namespace App\Http\Controllers;

use App\Categorization\Categorizer;
use App\Enums\CategorizedBy;
use App\Enums\CategoryType;
use App\Http\Requests\TransactionPartsRequest;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionPart;
use App\Models\User;
use App\Reports\ThresholdChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TransactionPartsController extends Controller
{
    /**
     * Replaces the parts the user may see (all of them for the admin) and sets the note. A member's hidden parts
     * are never read or written here.
     */
    public function update(TransactionPartsRequest $request, Transaction $transaction, Categorizer $categorizer): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<array{amount_huf_minor: int|string, category_id?: int|null, beneficiary_user_id?: int|null, is_hidden?: bool}> $parts */
        $parts = array_values($request->validated('parts'));
        /** @var array<int, CategoryType> $types */
        $types = Category::query()
            ->whereIn('id', array_filter(array_column($parts, 'category_id')))
            ->pluck('type', 'id')
            ->all();

        DB::transaction(function () use ($request, $transaction, $user, $parts, $types): void {
            $kept = TransactionPart::query()->where('transaction_id', $transaction->id);
            TransactionPart::query()->visibleTo($user)->where('transaction_id', $transaction->id)->delete();

            // New parts go after whatever stays, so the rows that stay keep their sort.
            $sort = $user->is_admin ? 0 : ((int) $kept->max('sort')) + 1;

            foreach ($parts as $index => $part) {
                $categoryId = $part['category_id'] ?? null;
                $expense = $categoryId === null || ($types[$categoryId] ?? null) === CategoryType::Expense;

                $transaction->parts()->create([
                    'amount_huf_minor' => (int) $part['amount_huf_minor'],
                    'category_id' => $categoryId,
                    'beneficiary_user_id' => $expense ? ($part['beneficiary_user_id'] ?? null) : null,
                    'categorized_by' => $categoryId === null ? null : CategorizedBy::Manual,
                    'is_hidden' => $user->is_admin && (bool) ($part['is_hidden'] ?? false),
                    'sort' => $sort + $index,
                ]);
            }

            $transaction->forceFill(['note' => $request->validated('note')])->save();
        });

        if ($transaction->counterparty_key !== null) {
            $categorizer->run($transaction->counterparty_key);
        }

        app(ThresholdChecker::class)->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mentve.']);

        return back();
    }
}
