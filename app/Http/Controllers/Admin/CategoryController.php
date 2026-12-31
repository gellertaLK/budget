<?php

namespace App\Http\Controllers\Admin;

use App\Categorization\Categorizer;
use App\Enums\CategoryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Category;
use App\Reports\ThresholdChecker;
use App\Support\CategoryTree;
use App\Support\SortOrder;
use App\Support\ThresholdMover;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        $categories = Category::query()->withCount(['parts', 'rules'])->orderBy('sort')->orderBy('id')->get()
            ->groupBy(fn (Category $category) => $category->parent_id ?? 0);

        return Inertia::render('admin/categories/index', [
            'categories' => $categories->get(0, collect())
                ->map(fn (Category $parent) => [
                    ...$this->present($parent),
                    'children' => $categories->get($parent->id, collect())
                        ->map(fn (Category $child) => $this->present($child))->values()->all(),
                ])->values()->all(),
        ]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $data = $request->categoryAttributes();

        Category::create([...$data, 'sort' => $this->nextSort($data['parent_id'])]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategória létrehozva.']);

        return to_route('admin.categories.index');
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $data = $request->categoryAttributes();

        DB::transaction(function () use ($category, $data) {
            if ($category->parent_id !== $data['parent_id']) {
                $data['sort'] = $this->nextSort($data['parent_id']);
            }

            $category->update($data);

            if ($data['parent_id'] !== null && $category->wasChanged('parent_id')) {
                ThresholdMover::move($category->id, $data['parent_id']);
            }

            // Children follow the parent's type; only expenses carry a default beneficiary.
            foreach ($category->children as $child) {
                $child->update([
                    'type' => $data['type'],
                    'default_beneficiary' => $data['type'] === CategoryType::Expense
                        ? ($child->default_beneficiary ?? $data['default_beneficiary'])
                        : null,
                ]);
            }
        });

        app(ThresholdChecker::class)->run();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategória mentve.']);

        return to_route('admin.categories.index');
    }

    public function destroy(Request $request, Category $category, Categorizer $categorizer): RedirectResponse
    {
        $moveTo = $request->filled('move_to') ? $request->integer('move_to') : null;

        $moved = DB::transaction(function () use ($category, $moveTo) {
            // Lock the rows in id order so two concurrent deletes cannot deadlock.
            $locked = Category::query()
                ->whereIn('id', array_filter([$category->id, $moveTo]))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $category = $locked->get($category->id) ?? abort(404);

            if ($category->system_key !== null) {
                throw ValidationException::withMessages(['category' => 'A rendszerkategória nem törölhető.']);
            }

            if ($category->children()->exists()) {
                throw ValidationException::withMessages(['category' => 'Előbb az alkategóriáit helyezd át vagy töröld.']);
            }

            $target = null;
            if ($moveTo !== null) {
                $target = $locked->get($moveTo);

                if ($target === null || $target->is($category) || $target->type !== $category->type) {
                    throw ValidationException::withMessages(['move_to' => 'Ugyanilyen típusú, másik kategóriát válassz.']);
                }
            }

            if (CategoryTree::isUsed($category) && $target === null) {
                throw ValidationException::withMessages(['move_to' => 'Használatban van: válaszd ki, hová kerüljenek a tételei.']);
            }

            $count = 0;
            if ($target !== null) {
                $count = $category->parts()->update(['category_id' => $target->id]);
                $category->rules()->update(['category_id' => $target->id]);
                ThresholdMover::move($category->id, $target->parent_id ?? $target->id);
            }
            $category->delete();

            return $target ? ['count' => $count, 'target' => $target->name] : null;
        });

        // Automatic parts now in the target follow its default beneficiary, unless their rule says otherwise.
        if ($moved !== null) {
            $categorizer->run();
        }

        app(ThresholdChecker::class)->run();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $moved && $moved['count'] > 0
                ? "Törölve, {$moved['count']} tétel áthelyezve ide: {$moved['target']}."
                : 'Kategória törölve.',
        ]);

        return to_route('admin.categories.index');
    }

    public function move(Request $request, Category $category): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        SortOrder::move(Category::query()->where('parent_id', $category->parent_id), $category, $direction);

        return back();
    }

    private function nextSort(?int $parentId): int
    {
        return ((int) Category::query()->where('parent_id', $parentId)->max('sort')) + SortOrder::STEP;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'type' => $category->type->value,
            'default_beneficiary' => $category->default_beneficiary?->value,
            'is_system' => $category->system_key !== null,
            'parts_count' => $category->parts_count,
            'rules_count' => $category->rules_count,
        ];
    }
}
