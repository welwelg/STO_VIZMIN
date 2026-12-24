<?php

namespace App\Models;

use App\Enums\PermissionName;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * One entry in the change history. It keeps names as they were at the time, so
 * it still reads correctly after a user or record is renamed or deleted.
 *
 * @property string|null $causer_name
 * @property string|null $causer_branch
 * @property string|null $subject_label
 */
class Activity extends BaseActivity
{
    /**
     * Field names that do not read well when made from the column name.
     */
    private const array FIELD_LABELS = [
        'branch.name' => 'Branch',
        'is_active' => 'Active',
        'two_factor_confirmed_at' => 'Two-factor login',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The change history cannot be edited.'));
        static::deleting(fn () => throw new LogicException('The change history cannot be deleted.'));
    }

    /**
     * A short name for a kind of record, such as "user" for the User model.
     */
    public static function typeKey(string $subjectType): string
    {
        return Str::kebab(class_basename($subjectType));
    }

    public static function typeLabel(string $subjectType): string
    {
        return Str::ucfirst(Str::lower(Str::headline(class_basename($subjectType))));
    }

    /**
     * The changed fields with their old and new value, ready to show. A secret
     * field, such as a password, has no old value at all.
     *
     * @return list<array{field: string, old?: string|null, new: string|null}>
     */
    public function fieldChanges(): array
    {
        $old = $this->attribute_changes['old'] ?? [];
        $new = $this->attribute_changes['attributes'] ?? [];
        $changes = [];

        foreach (array_keys([...$old, ...$new]) as $field) {
            $change = [
                'field' => self::FIELD_LABELS[$field] ?? Str::headline($field),
                'old' => $this->displayValue($field, $old[$field] ?? null),
                'new' => $this->displayValue($field, $new[$field] ?? null),
            ];

            // A new or deleted record lists all its fields, also the empty ones.
            if ($change['old'] === $change['new']) {
                continue;
            }

            if ($this->event === 'updated' && ! array_key_exists($field, $old)) {
                unset($change['old']);
            }

            $changes[] = $change;
        }

        return $changes;
    }

    private function displayValue(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null, $value === '', $value === [] => null,
            is_bool($value) => $value ? 'Yes' : 'No',
            $field === 'permissions' && is_array($value) => implode(', ', array_map(
                fn (string $name): string => PermissionName::tryFrom($name)?->label() ?? $name,
                $value,
            )),
            is_array($value) => implode(', ', $value),
            Str::endsWith($field, '_at') => Carbon::parse($value)->setTimezone(config('app.timezone'))->format('M j, Y g:i A'),
            default => (string) $value,
        };
    }
}
