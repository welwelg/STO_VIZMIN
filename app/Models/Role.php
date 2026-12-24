<?php

namespace App\Models;

use App\Concerns\RecordsHistory;
use Spatie\Permission\Models\Role as BaseRole;

class Role extends BaseRole
{
    use RecordsHistory;

    /**
     * @return list<string>
     */
    protected function historyAttributes(): array
    {
        return ['name'];
    }
}
