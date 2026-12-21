<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/users/index', [
            'users' => User::query()->orderBy('name')->orderBy('id')->get()
                ->map(fn (User $user) => $this->present($user))->all(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/users/form', ['user' => null]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        User::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Felhasználó létrehozva.']);

        return to_route('admin.users.index');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('admin/users/form', ['user' => $this->present($user)]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $user->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Felhasználó mentve.']);

        return to_route('admin.users.index');
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Saját magadat nem tilthatod le.']);

            return back();
        }

        $user->update(['is_active' => false]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} letiltva."]);

        return back();
    }

    public function activate(User $user): RedirectResponse
    {
        $user->update(['is_active' => true]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} engedélyezve."]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'isAdmin' => $user->is_admin,
            'isActive' => $user->is_active,
        ];
    }
}
