<?php

namespace App\Http\Controllers\Settings;

use App\Enums\CategoryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ThresholdRequest;
use App\Models\Category;
use App\Models\SpendingThreshold;
use App\Reports\MonthlySpending;
use App\Reports\ThresholdChecker;
use App\Reports\ThresholdStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ThresholdController extends Controller
{
    public function edit(Request $request, MonthlySpending $spending): Response
    {
        $user = $request->user();

        return Inertia::render('settings/thresholds', [
            'thresholds' => ThresholdStatus::for($user, CarbonImmutable::now('Europe/Budapest'), $spending),
            'categories' => Category::query()
                ->where('type', CategoryType::Expense)->whereNull('parent_id')
                ->orderBy('sort')->orderBy('id')->get()
                ->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->name])
                ->all(),
            'warning_percent' => $user->threshold_warning_percent,
        ]);
    }

    public function store(ThresholdRequest $request): RedirectResponse
    {
        $request->user()->thresholds()->create($request->thresholdAttributes());

        app(ThresholdChecker::class)->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Küszöb mentve.']);

        return back();
    }

    public function update(ThresholdRequest $request, SpendingThreshold $threshold): RedirectResponse
    {
        $threshold->update($request->thresholdAttributes());

        app(ThresholdChecker::class)->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Küszöb mentve.']);

        return back();
    }

    public function destroy(Request $request, SpendingThreshold $threshold): RedirectResponse
    {
        $this->authorizeOwner($request, $threshold);

        $threshold->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Küszöb törölve.']);

        return back();
    }

    public function warning(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'percent' => ['exclude_if:enabled,false', 'required', 'integer', 'min:50', 'max:99'],
        ]);

        $request->user()->update([
            'threshold_warning_percent' => $validated['enabled'] ? $validated['percent'] : null,
        ]);

        app(ThresholdChecker::class)->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mentve.']);

        return back();
    }

    private function authorizeOwner(Request $request, SpendingThreshold $threshold): void
    {
        abort_unless($threshold->user_id === $request->user()->id, 404);
    }
}
