<?php

namespace App\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Writes every change to a model to the change history. Add it to a model and,
 * if its fillable columns are not what to record, override historyAttributes().
 * For lists kept in other tables, such as roles, use the RecordListChange action.
 */
trait RecordsHistory
{
    use LogsActivity {
        buildChanges as private buildRecordedChanges;
    }

    /**
     * The fields to record. Use "branch.name" to record a relation by name.
     *
     * @return list<string>
     */
    protected function historyAttributes(): array
    {
        return array_values($this->getFillable());
    }

    /**
     * Fields that are only recorded as changed, never with their value.
     *
     * @return list<string>
     */
    protected function secretHistoryAttributes(): array
    {
        return [];
    }

    /**
     * What to call this record in the history, also after it is deleted.
     */
    public function historyLabel(): string
    {
        return (string) ($this->getAttribute('name') ?? "#{$this->getKey()}");
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->historyAttributes())
            ->logExcept($this->secretHistoryAttributes())
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Save the change and its history together, or neither.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        return $this->getConnection()->transaction(fn (): bool => parent::save($options));
    }

    /**
     * Delete the record and write its history together, or neither.
     */
    public function delete(): ?bool
    {
        return $this->getConnection()->transaction(fn (): ?bool => parent::delete());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function buildChanges(string $processingEvent): array
    {
        $changes = $this->buildRecordedChanges($processingEvent);

        if ($processingEvent === 'updated') {
            foreach ($this->secretHistoryAttributes() as $attribute) {
                if ($this->wasChanged($attribute)) {
                    $changes['attributes'][$attribute] = 'Changed';
                }
            }
        }

        return $changes;
    }
}
