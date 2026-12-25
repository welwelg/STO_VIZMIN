<?php

namespace App\Actions\Users;

use App\Actions\History\RecordListChange;
use App\Models\User;

class SaveUser
{
    public function __construct(
        private KeepActiveAdmin $keepActiveAdmin,
        private RecordListChange $recordListChange,
    ) {}

    /**
     * Create a user, or update the given one.
     *
     * @param  array{name: string, email: string, branch_id: int|null, is_active: bool, password?: string}  $attributes
     * @param  list<string>|null  $roles  Null leaves the roles as they are.
     */
    public function handle(array $attributes, ?array $roles, ?User $user = null): User
    {
        $errorKey = $attributes['is_active'] ? 'roles' : 'is_active';

        return $this->keepActiveAdmin->handle($errorKey, function () use ($attributes, $roles, $user): User {
            $user ??= new User;

            $user->fill($attributes)->save();

            // The admin knows the user, so the account skips email verification.
            // It also helps someone who changed their own email to a wrong one.
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }

            if ($roles !== null) {
                $oldRoles = $user->roles()->pluck('name')->all();

                $user->syncRoles($roles);

                $this->recordListChange->handle($user, 'roles', $oldRoles, $roles);
            }

            return $user;
        });
    }
}
