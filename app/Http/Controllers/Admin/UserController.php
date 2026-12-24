<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUserRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * List users, optionally filtered by name or email.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $search = $request->string('search')->trim()->toString();

        $users = User::query()
            ->with('roles:id,name')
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

        return Inertia::render('admin/users/index', [
            'users' => $users->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'verified' => $user->hasVerifiedEmail(),
                'roles' => $user->roles->pluck('name'),
                'joined' => $user->created_at?->format('M j, Y'),
            ]),
            'filters' => ['search' => $search],
            'roles' => Role::where('guard_name', 'web')->orderBy('name')->pluck('name'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Create a user. Accounts made by an admin skip email verification.
     */
    public function store(SaveUserRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $user = User::create($request->safe()->only(['name', 'email', 'password']));
            $user->markEmailAsVerified();
            $user->syncRoles($request->validated('roles', []));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User created.')]);

        return back();
    }

    /**
     * Update a user. A blank password keeps the current one.
     */
    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $user->fill($request->safe()->only(['name', 'email']));

            if ($request->filled('password')) {
                $user->password = $request->validated('password');
            }

            $user->save();

            $user->syncRoles($request->validated('roles', []));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User updated.')]);

        return back();
    }

    /**
     * Delete a user other than the one signed in.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 403, __('You cannot delete your own account here.'));

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User deleted.')]);

        return back();
    }
}
