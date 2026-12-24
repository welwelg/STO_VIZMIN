<?php

namespace App\Actions\History;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Activitylog\Actions\LogActivityAction;

/**
 * Adds to every history entry who made the change, their branch at that time,
 * and the name of the record. Registered in config/activitylog.php.
 */
class LogActivity extends LogActivityAction
{
    protected function beforeActivityLogged(Model $activity): void
    {
        parent::beforeActivityLogged($activity);

        $causer = $activity->getRelationValue('causer');
        $subject = $activity->getRelationValue('subject');

        if ($causer instanceof User) {
            $activity->setAttribute('causer_name', $causer->name);
            $activity->setAttribute('causer_branch', $causer->branch?->name);
        }

        if ($subject instanceof Model && method_exists($subject, 'historyLabel')) {
            $activity->setAttribute('subject_label', Str::limit($subject->historyLabel(), 250));
        }
    }
}
