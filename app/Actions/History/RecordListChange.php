<?php

namespace App\Actions\History;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Records a change to a list that is not a column of the record, such as the
 * roles of a user. Call it in the same transaction as the change.
 */
class RecordListChange
{
    /**
     * @param  array<int, string>  $old
     * @param  array<int, string>  $new
     */
    public function handle(Model $record, string $field, array $old, array $new): void
    {
        sort($old);
        sort($new);

        if ($old === $new) {
            return;
        }

        activity()
            ->performedOn($record)
            ->event(ActivityEvent::Updated)
            ->withChanges(['attributes' => [$field => $new], 'old' => [$field => $old]])
            ->log(ActivityEvent::Updated->value);
    }
}
