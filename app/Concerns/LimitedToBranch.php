<?php

namespace App\Concerns;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The branch rule: without branches.view_all, a user only reaches what goes to
 * their own branch. Lists, searches and policies all use it from here.
 */
trait LimitedToBranch
{
    /**
     * Keep only the records that go to this branch.
     *
     * @param  Builder<static>  $query
     */
    abstract protected function limitToBranch(Builder $query, int $branchId): void;

    /**
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can(PermissionName::ViewAllBranches)) {
            return;
        }

        if ($user->branch_id === null) {
            $query->whereKey([]);

            return;
        }

        $this->limitToBranch($query, $user->branch_id);
    }

    public function isVisibleTo(User $user): bool
    {
        return static::query()->whereKey($this->getKey())->visibleTo($user)->exists();
    }
}
