<?php

namespace App\Models;

use App\Concerns\LimitedToBranch;
use Database\Factories\DestinationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string|null $code Such as "AD01" in the Excel files.
 * @property string $name
 * @property int $branch_id
 */
#[Fillable(['code', 'name', 'branch_id', 'is_active'])]
class Destination extends MasterRecord
{
    /** @use HasFactory<DestinationFactory> */
    use HasFactory, LimitedToBranch;

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    protected function historyAttributes(): array
    {
        return ['code', 'name', 'branch.name', 'is_active'];
    }

    /**
     * @return HasMany<Sto, $this>
     */
    public function stos(): HasMany
    {
        return $this->hasMany(Sto::class);
    }

    public function usageRelations(): array
    {
        return ['stos' => 'STO'];
    }

    protected function limitToBranch(Builder $query, int $branchId): void
    {
        $query->where('branch_id', $branchId);
    }
}
