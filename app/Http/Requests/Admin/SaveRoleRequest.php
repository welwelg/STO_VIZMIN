<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Role;

class SaveRoleRequest extends FormRequest
{
    public function authorize(): Response
    {
        $role = $this->managedRole();

        return $role ? Gate::inspect('update', $role) : Gate::inspect('create', Role::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(PermissionName::class)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->nameIsTaken()) {
                    $validator->errors()->add('name', __('There is already a role with this name.'));
                }

                $usersWithoutBranch = $this->usersLeftWithoutBranch();

                if ($usersWithoutBranch > 0) {
                    $validator->errors()->add('permissions', trans_choice(
                        ':count user with this role has no branch, so it cannot enter arrival dates. Set their branch first.|:count users with this role have no branch, so it cannot enter arrival dates. Set their branches first.',
                        $usersWithoutBranch,
                    ));
                }
            },
        ];
    }

    /**
     * Names differing only in case look the same on screen, so they count as taken.
     */
    private function nameIsTaken(): bool
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->whereRaw('lower(name) = ?', [Str::lower($this->string('name')->toString())])
            ->when($this->managedRole(), fn ($query, Role $role) => $query->whereKeyNot($role->getKey()))
            ->exists();
    }

    /**
     * Users of this role who need a branch before the role may update arrivals.
     */
    private function usersLeftWithoutBranch(): int
    {
        $role = $this->managedRole();

        if (! $role || ! in_array(PermissionName::UpdateArrivals->value, (array) $this->input('permissions'), true)) {
            return 0;
        }

        return User::query()
            ->whereNull('branch_id')
            ->whereRelation('roles', 'id', $role->getKey())
            ->count();
    }

    /**
     * The role being updated, or null when creating one.
     */
    private function managedRole(): ?Role
    {
        $role = $this->route('role');

        return $role instanceof Role ? $role : null;
    }
}
