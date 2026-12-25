<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\DeleteUser;
use App\Actions\Users\SaveUser;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUserRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * List users, optionally filtered by name or email.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $search = $request->string('search')->trim()->toString();

        $users = User::query()
            ->with(['roles', 'permissions', 'branch:id,name'])
            ->when($search !== '', fn (Builder $query) => $query->whereAny(
                ['name', 'email'],
                'like',
                '%'.addcslashes($search, '%_\\').'%',
            ))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        // Deleting the last user on a page would otherwise leave an empty page.
        if ($users->currentPage() > $users->lastPage()) {
            return redirect($users->url($users->lastPage()));
        }

        $canAssignRoles = $request->user()->can(PermissionName::ManageRoles);

        return Inertia::render('admin/users/index', [
            'users' => $users->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'verified' => $user->hasVerifiedEmail(),
                'roles' => $user->roles->pluck('name'),
                'branch' => $user->branch?->only(['id', 'name']),
                'active' => $user->is_active,
                'joined' => $user->created_at?->format('M j, Y'),
                'can' => [
                    'update' => $request->user()->can('update', $user),
                    'delete' => $request->user()->can('delete', $user),
                ],
            ]),
            'filters' => ['search' => $search],
            'canAssignRoles' => $canAssignRoles,
            'roles' => $canAssignRoles
                ? Role::where('guard_name', 'web')->orderBy('name')->pluck('name')
                : [],
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name', 'is_active'])
                ->map(fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'active' => $branch->is_active,
                ]),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(SaveUserRequest $request, SaveUser $saveUser): RedirectResponse
    {
        $saveUser->handle($request->userAttributes(), $request->roles());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User created.')]);

        return back();
    }

    public function update(SaveUserRequest $request, User $user, SaveUser $saveUser): RedirectResponse
    {
        $saveUser->handle($request->userAttributes(), $request->roles(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User updated.')]);

        return back();
    }

    public function destroy(User $user, DeleteUser $deleteUser): RedirectResponse
    {
        Gate::authorize('delete', $user);

        $deleteUser->handle($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User deleted.')]);

        return back();
    }
}
