<?php

namespace App\Actions\Users;

use App\Models\User;

class DeleteUser
{
    public function __construct(private KeepActiveAdmin $keepActiveAdmin) {}

    /**
     * @param  string  $errorKey  The form field that shows an error.
     */
    public function handle(User $user, string $errorKey = 'user'): void
    {
        $this->keepActiveAdmin->handle($errorKey, fn (): ?bool => $user->delete());
    }
}
