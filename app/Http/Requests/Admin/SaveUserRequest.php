<?php

namespace App\Http\Requests\Admin;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\PermissionName;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Role;

class SaveUserRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    public function authorize(): Response
    {
        $user = $this->managedUser();

        return $user ? Gate::inspect('update', $user) : Gate::inspect('create', User::class);
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (config('fortify.lowercase_usernames') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->managedUser();

        return [
            ...$this->profileRules($user?->id),
            'password' => $user
                ? ['nullable', 'string', Password::default(), 'confirmed']
                : $this->passwordRules(),
            'branch_id' => ['nullable', 'integer', Rule::exists(Branch::class, 'id')],
            'is_active' => ['required', 'boolean'],
            'roles' => $this->canAssignRoles() ? ['array'] : ['prohibited'],
            'roles.*' => ['string', 'distinct', Rule::exists(Role::class, 'name')->where('guard_name', 'web')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'roles.prohibited' => __('You are not allowed to assign roles.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['roles', 'roles.*', 'branch_id', 'is_active'])) {
                    return;
                }

                $this->stopSelfLockout($validator);
                $this->requireBranchForArrivals($validator);
            },
        ];
    }

    /**
     * The user's own columns, without a blank password, which keeps the current one.
     *
     * @return array{name: string, email: string, branch_id: int|null, is_active: bool, password?: string}
     */
    public function userAttributes(): array
    {
        return [
            'name' => $this->validated('name'),
            'email' => $this->validated('email'),
            'branch_id' => $this->filled('branch_id') ? $this->integer('branch_id') : null,
            'is_active' => $this->boolean('is_active'),
            ...($this->filled('password') ? ['password' => $this->validated('password')] : []),
        ];
    }

    /**
     * The roles to set, or null to leave them alone.
     *
     * @return list<string>|null
     */
    public function roles(): ?array
    {
        return $this->canAssignRoles() ? array_values($this->validated('roles', [])) : null;
    }

    private function stopSelfLockout(Validator $validator): void
    {
        $user = $this->managedUser();

        if (! $user?->is($this->user())) {
            return;
        }

        if (! $this->boolean('is_active')) {
            $validator->errors()->add('is_active', __('You cannot deactivate your own account.'));
        }

        if ($user->isAdmin() && ! in_array(User::ADMIN_ROLE, $this->rolesAfterSaving(), true)) {
            $validator->errors()->add('roles', __('You cannot remove your own admin role.'));
        }
    }

    /**
     * Someone who enters arrival dates does so for one branch. The admin role
     * has that permission too, but is not tied to a branch.
     */
    private function requireBranchForArrivals(Validator $validator): void
    {
        if ($this->filled('branch_id')) {
            return;
        }

        $role = Role::query()
            ->where('guard_name', 'web')
            ->where('name', '!=', User::ADMIN_ROLE)
            ->whereIn('name', $this->rolesAfterSaving())
            ->whereRelation('permissions', 'name', PermissionName::UpdateArrivals->value)
            ->orderBy('name')
            ->value('name');

        if ($role !== null) {
            $validator->errors()->add('branch_id', __('Choose a branch. The :role role enters arrival dates for one branch.', ['role' => $role]));
        }
    }

    /**
     * @return list<string>
     */
    private function rolesAfterSaving(): array
    {
        return $this->canAssignRoles()
            ? array_values((array) $this->input('roles', []))
            : array_values($this->managedUser()?->roles->pluck('name')->all() ?? []);
    }

    private function canAssignRoles(): bool
    {
        return $this->user()->can(PermissionName::ManageRoles);
    }

    /**
     * The user being updated, or null when creating one.
     */
    private function managedUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
