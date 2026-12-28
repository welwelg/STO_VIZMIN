<?php

namespace App\Models;

use App\Concerns\RecordsHistory;
use Database\Factories\StoItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One line of a DR. The same product may repeat, so the line number tells the
 * lines apart. It only changes when the item moves to another DR.
 *
 * @property int $id
 * @property int $sto_dr_id
 * @property int $line_number
 * @property int $product_id
 * @property int $quantity
 * @property string|null $weeks_cover
 * @property string|null $str_ref
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['line_number', 'product_id', 'quantity', 'weeks_cover', 'str_ref'])]
class StoItem extends Model
{
    /** @use HasFactory<StoItemFactory> */
    use HasFactory, RecordsHistory;

    /**
     * @return BelongsTo<StoDr, $this>
     */
    public function dr(): BelongsTo
    {
        return $this->belongsTo(StoDr::class, 'sto_dr_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<ShipmentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(ShipmentAllocation::class);
    }

    /**
     * The allocation of a row of the full table, which selects allocation_id.
     * An item that is split over trips has one row for each.
     *
     * @return BelongsTo<ShipmentAllocation, $this>
     */
    public function tableAllocation(): BelongsTo
    {
        return $this->belongsTo(ShipmentAllocation::class, 'allocation_id');
    }

    /**
     * Search by STO #, DR #, item code or product description. It looks these
     * up first, because comparing every item with its own takes seconds.
     *
     * @param  Builder<StoItem>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $pattern = '%'.addcslashes($search, '%_\\').'%';

        // Lists put together, because one OR reads every item. See Shipment::scopeSearch().
        $drs = StoDr::query()->select('id')->whereLike('dr_number', $pattern)
            ->union(StoDr::query()->select('id')->whereIn('sto_id', Sto::query()->select('id')->whereLike('sto_number', $pattern)));
        $found = self::query()->select('id')
            ->whereIn('product_id', Product::query()->select('id')->whereAny(['item_code', 'description'], 'like', $pattern))
            ->union(self::query()->select('id')->whereIn('sto_dr_id', DB::query()->select('id')->fromSub($drs, 'found_drs')));

        $query->whereIn('sto_items.id', DB::query()->select('id')->fromSub($found, 'found_items'));
    }

    /**
     * The items that still have quantity left to load.
     *
     * @param  Builder<StoItem>  $query
     */
    public function scopeNotFullyLoaded(Builder $query): void
    {
        $query->where('sto_items.quantity', '>', ShipmentAllocation::query()
            ->selectRaw('coalesce(sum(shipment_allocations.quantity), 0)')
            ->whereColumn('sto_item_id', 'sto_items.id'));
    }

    /**
     * The Weeks Cover of several items: one number, or the lowest and highest.
     *
     * @param  Collection<int, covariant self>  $items
     */
    public static function weeksCoverOf(Collection $items): ?string
    {
        $weeks = $items->pluck('weeks_cover')->whereNotNull()->map(fn (string $weeks): float => (float) $weeks);

        return match ($weeks->unique()->count()) {
            0 => null,
            1 => (string) $weeks->first(),
            default => "{$weeks->min()} to {$weeks->max()}",
        };
    }

    public function historyLabel(): string
    {
        return "{$this->dr?->historyLabel()}, line {$this->line_number}";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['weeks_cover' => 'decimal:2'];
    }

    /**
     * @return list<string>
     */
    protected function historyAttributes(): array
    {
        return ['dr.dr_number', 'product.item_code', 'quantity', 'weeks_cover', 'str_ref'];
    }
}
