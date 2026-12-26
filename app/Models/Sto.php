<?php

namespace App\Models;

use App\Concerns\LimitedToBranch;
use App\Concerns\RecordsHistory;
use App\Enums\OverallStatusCode;
use App\Enums\PermissionName;
use Carbon\CarbonImmutable;
use Database\Factories\StoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A stock transfer order: what one plant sends to one destination.
 *
 * @property int $id
 * @property string $sto_number
 * @property int $source_plant_id
 * @property int $destination_id
 * @property string|null $source_area
 * @property Carbon|null $sto_date
 * @property Carbon|null $transmittal_date
 * @property string|null $plan_to_dispatch_transmittal
 * @property string|null $weeks_cover
 * @property string|null $str_ref
 * @property string|null $critical_rdd The Planner's exact words. Never compute or tidy it.
 * @property string|null $notes
 * @property int $version Goes up with every save, to catch two people saving at once.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'sto_number', 'source_plant_id', 'destination_id', 'source_area', 'sto_date', 'transmittal_date',
    'plan_to_dispatch_transmittal', 'weeks_cover', 'str_ref', 'critical_rdd', 'notes',
])]
class Sto extends Model
{
    /** @use HasFactory<StoFactory> */
    use HasFactory, LimitedToBranch, RecordsHistory;

    /**
     * Stands in for a month, because the STO date is optional.
     */
    public const string NO_DATE = 'none';

    /**
     * @return BelongsTo<SourcePlant, $this>
     */
    public function sourcePlant(): BelongsTo
    {
        return $this->belongsTo(SourcePlant::class);
    }

    /**
     * @return BelongsTo<Destination, $this>
     */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    /**
     * @return HasMany<StoDr, $this>
     */
    public function drs(): HasMany
    {
        return $this->hasMany(StoDr::class)->orderBy('id');
    }

    /**
     * @return HasManyThrough<StoItem, StoDr, $this>
     */
    public function items(): HasManyThrough
    {
        return $this->hasManyThrough(StoItem::class, StoDr::class);
    }

    /**
     * The items on a delivered trip, whose product this user may not replace.
     *
     * @return Collection<int, int> The product ID of each item ID.
     */
    public function lockedProductsFor(User $user): Collection
    {
        if ($user->can(PermissionName::ManageDelivered)) {
            return new Collection;
        }

        return $this->allocations()
            ->whereHas('shipment', fn (Builder $query) => $query->whereNotNull('delivered_date'))
            ->with('item:id,product_id')
            ->get()
            ->pluck('item.product_id', 'sto_item_id');
    }

    /**
     * The DRs and items as they are, in the shape SaveSto expects, to change
     * one of them.
     *
     * @return list<array{id: int, dr_number: string|null, items: list<array{id: int, product_id: int, quantity: int}>}>
     */
    public function drInputs(): array
    {
        return array_values($this->drs()->with('items')->get()
            ->map(fn (StoDr $dr): array => [
                'id' => $dr->id,
                'dr_number' => $dr->dr_number,
                'items' => array_values($dr->items
                    ->map(fn (StoItem $item): array => [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'quantity' => $item->quantity,
                    ])
                    ->all()),
            ])
            ->all());
    }

    /**
     * What is loaded from this STO, on any trip.
     *
     * @return Builder<ShipmentAllocation>
     */
    public function allocations(): Builder
    {
        return ShipmentAllocation::query()->whereRelation('item.dr', 'sto_id', $this->id);
    }

    /**
     * Where the STO is: the overall status of each container it is in, or New
     * when nothing is loaded yet. Needs the containers of the items to be loaded.
     *
     * @param  Collection<int, StoItem>  $items
     * @return list<string>
     */
    public static function statusesOf(Collection $items): array
    {
        $statuses = $items->flatMap->allocations->map(fn (ShipmentAllocation $allocation) => $allocation->shipment?->overallStatus)->filter();

        return array_values($statuses->isEmpty()
            ? once(fn (): array => OverallStatus::query()->where('code', OverallStatusCode::New)->pluck('name')->all())
            : $statuses->unique('id')->sortBy('sort_order')->pluck('name')->all());
    }

    /**
     * Keep the STOs dated in one month, such as "2026-12", or those without a date.
     *
     * @param  Builder<Sto>  $query
     */
    public function scopeInMonth(Builder $query, string $month): void
    {
        if ($month === self::NO_DATE) {
            $query->whereNull('sto_date');

            return;
        }

        $start = CarbonImmutable::createFromFormat('!Y-m', $month);

        $query->where('sto_date', '>=', $start->toDateString())
            ->where('sto_date', '<', $start->addMonth()->toDateString());
    }

    public function historyLabel(): string
    {
        return $this->sto_number;
    }

    /**
     * @return list<string>
     */
    protected function historyAttributes(): array
    {
        return [
            'sto_number', 'sourcePlant.name', 'destination.name', 'source_area', 'sto_date', 'transmittal_date',
            'plan_to_dispatch_transmittal', 'weeks_cover', 'str_ref', 'critical_rdd', 'notes',
        ];
    }

    protected function limitToBranch(Builder $query, int $branchId): void
    {
        $query->whereRelation('destination', 'branch_id', $branchId);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sto_date' => 'date',
            'transmittal_date' => 'date',
        ];
    }
}
