<?php

namespace App\Actions\Roles;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class DeleteRole
{
    /**
     * Delete a role that nobody has.
     *
     * @throws ValidationException
     */
    public function handle(Role $role): void
    {
        DB::transaction(function () use ($role): void {
            // Hold the role, so it cannot be given to someone while it is deleted.
            Role::query()->whereKey($role->getKey())->lockForUpdate()->first();

            $userCount = $role->users()->count();

            if ($userCount > 0) {
                throw ValidationException::withMessages([
                    'role' => trans_choice(
                        ':count user still has this role. Remove it from them first.|:count users still have this role. Remove it from them first.',
                        $userCount,
                    ),
                ]);
            }

            $role->delete();
        });
    }
}
