<?php

namespace App\Models;

/**
 * A step a shipment can be in. Built-in statuses have a fixed code, because the
 * date rules depend on them. The admin can rename and reorder them, and add more.
 *
 * @property string|null $code
 * @property string $name
 * @property int $sort_order
 */
abstract class Status extends MasterRecord
{
    public function isBuiltIn(): bool
    {
        return $this->code !== null;
    }
}
