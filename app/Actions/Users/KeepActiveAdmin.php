<?php

namespace App\Actions\Users;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class KeepActiveAdmin
{
    /**
     * Run a change to a user, and undo it if no active admin would remain.
     *
     * @template TResult
     *
     * @param  string  $errorKey  The form field that shows the error.
     * @param  Closure(): TResult  $change
     * @return TResult
     *
     * @throws ValidationException
     */
    public function handle(string $errorKey, Closure $change): mixed
    {
        return DB::transaction(function () use ($errorKey, $change): mixed {
            // One change at a time, so two admins cannot remove each other at once.
            Role::query()->where('name', User::ADMIN_ROLE)->lockForUpdate()->first();

            $hadActiveAdmin = $this->activeAdminExists();

            $result = $change();

            if ($hadActiveAdmin && ! $this->activeAdminExists()) {
                throw ValidationException::withMessages([
                    $errorKey => __('This is the last active admin. Make someone else an admin first.'),
                ]);
            }

            return $result;
        });
    }

    private function activeAdminExists(): bool
    {
        return User::query()
            ->where('is_active', true)
            ->whereRelation('roles', 'name', User::ADMIN_ROLE)
            ->exists();
    }
}
