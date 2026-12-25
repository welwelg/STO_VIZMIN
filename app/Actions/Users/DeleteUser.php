<?php

namespace App\Actions\Users;

use App\Actions\History\RecordListChange;
use App\Models\User;

class DeleteUser
{
    public function __construct(
        private KeepActiveAdmin $keepActiveAdmin,
        private RecordListChange $recordListChange,
    ) {}

    /**
     * @param  string  $errorKey  The form field that shows an error.
     */
    public function handle(User $user, string $errorKey = 'user'): void
    {
        $this->keepActiveAdmin->handle($errorKey, function () use ($user): void {
            $this->recordListChange->handle($user, 'roles', $user->roles()->pluck('name')->all(), []);

            $user->delete();
        });
    }
}
