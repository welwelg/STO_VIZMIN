<?php

namespace App\Actions\Roles;

use App\Actions\History\RecordListChange;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteRole
{
    public function __construct(private RecordListChange $recordListChange) {}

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

            $this->recordListChange->handle($role, 'permissions', $role->permissions()->pluck('name')->all(), []);

            $role->delete();
        });
    }
}
