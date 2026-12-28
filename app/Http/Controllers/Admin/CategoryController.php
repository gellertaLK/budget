<?php

namespace App\Http\Controllers\Admin;

use App\Categorization\Categorizer;
use App\Enums\CategoryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Category;
use App\Support\CategoryTree;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    private const int SORT_STEP = 10;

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
            }
            $category->delete();

            return $target ? ['count' => $count, 'target' => $target->name] : null;
        });

        // Automatic parts now in the target follow its default beneficiary, unless their rule says otherwise.
        if ($moved !== null) {
            $categorizer->run();
        }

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

        DB::transaction(function () use ($category, $direction) {
            $siblings = Category::query()->where('parent_id', $category->parent_id)
                ->orderBy('sort')->orderBy('id')->lockForUpdate()->get()->values();

            $from = $siblings->search(fn (Category $sibling) => $sibling->is($category));
            $to = $direction === 'up' ? $from - 1 : $from + 1;

            if ($from === false || ! isset($siblings[$to])) {
                return;
            }

            [$a, $b] = [$siblings[$from], $siblings[$to]];

            if ($a->sort === $b->sort) {
                // Ties leave nothing to swap, so number the whole level in its new order.
                $order = $siblings->all();
                [$order[$from], $order[$to]] = [$b, $a];
                foreach ($order as $position => $sibling) {
                    $sibling->update(['sort' => ($position + 1) * self::SORT_STEP]);
                }

                return;
            }

            [$sortA, $sortB] = [$a->sort, $b->sort];
            $a->update(['sort' => $sortB]);
            $b->update(['sort' => $sortA]);
        });

        return back();
    }

    private function nextSort(?int $parentId): int
    {
        return ((int) Category::query()->where('parent_id', $parentId)->max('sort')) + self::SORT_STEP;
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
