<?php

namespace App\Models;

use App\Concerns\RecordsHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * A record in one of the lists the admin manages, such as a trucker or a
 * branch. Once other records use it, it can only be deactivated.
 *
 * @property int $id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
abstract class MasterRecord extends Model
{
    use RecordsHistory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * How a name or code is compared with what people write in files, so
     * "PIER TO PIER" and "PETPLANT" are found too.
     */
    public static function fileKey(string $written): string
    {
        return Str::lower((string) preg_replace('/[^\pL\pN]+/u', '', $written));
    }

    /**
     * What a new form may choose from: active records, and the one already
     * saved on the record being edited, even if it was deactivated since.
     */
    public static function selectableRule(?int $currentId = null): Exists
    {
        return Rule::exists(static::class, 'id')->where(
            fn (QueryBuilder $query) => $query->where(
                fn (QueryBuilder $query) => $query->where('is_active', true)->orWhere('id', $currentId),
            ),
        );
    }

    /**
     * What to call this record on the screen.
     */
    public function label(): string
    {
        return (string) $this->getAttribute('name');
    }

    /**
     * The records as the options of a select field.
     *
     * @param  Builder<covariant MasterRecord>  $query
     * @return list<array{value: string, label: string, active: bool}>
     */
    public static function choices(Builder $query): array
    {
        return array_values($query->orderBy('name')->get()
            ->map(fn (MasterRecord $record): array => [
                'value' => (string) $record->id,
                'label' => $record->label(),
                'active' => $record->is_active,
            ])->all());
    }

    /**
     * The relations that keep this record from being deleted, each with the
     * word for one of them.
     *
     * @return array<string, string>
     */
    public function usageRelations(): array
    {
        return [];
    }

    /**
     * What uses this record, such as "2 users and 1 destination", or null.
     */
    public function usage(): ?string
    {
        $this->loadMissingUsageCounts();

        $parts = [];

        foreach ($this->usageRelations() as $relation => $noun) {
            $count = (int) $this->getAttribute(Str::snake($relation).'_count');

            if ($count > 0) {
                $parts[] = "{$count} {$noun}".($count === 1 ? '' : 's');
            }
        }

        return $parts === [] ? null : Arr::join($parts, ', ', ' and ');
    }

    /**
     * Built-in records are used by the program itself, so they always stay.
     */
    public function isBuiltIn(): bool
    {
        return false;
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeWithUsage(Builder $query): void
    {
        $query->withCount(array_keys($this->usageRelations()));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    private function loadMissingUsageCounts(): void
    {
        $missing = array_filter(
            array_keys($this->usageRelations()),
            fn (string $relation): bool => ! array_key_exists(Str::snake($relation).'_count', $this->getAttributes()),
        );

        if ($missing !== []) {
            $this->loadCount(array_values($missing));
        }
    }
}
