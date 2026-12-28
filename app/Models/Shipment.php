<?php

namespace App\Models;

use App\Concerns\LimitedToBranch;
use App\Concerns\RecordsHistory;
use App\Enums\LoadType;
use App\Enums\PermissionName;
use App\Enums\TripFigure;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One trip: a single container load, with one or more STOs inside. The same
 * container can return later, so its CV Ref. is not unique. The ID is the trip
 * number.
 *
 * @property int $id
 * @property int $monitoring_period_id
 * @property int $branch_id The branch of its destinations.
 * @property int|null $shipping_line_id
 * @property int|null $trucker_id
 * @property int|null $shipment_mode_id
 * @property int $warehouse_status_id
 * @property int|null $pier_status_id
 * @property int $overall_status_id
 * @property string|null $cv_ref
 * @property string|null $cv_ref_clean
 * @property string|null $first_leg_sd_ref The shipment document of the warehouse, from SAP.
 * @property string|null $sd_ref Of the second leg. Always entered by hand.
 * @property string|null $booking_no
 * @property string|null $vessel
 * @property string|null $plate_number
 * @property Carbon|null $booking_date
 * @property Carbon|null $dispatch_schedule
 * @property string|null $call_time_from
 * @property string|null $call_time_to
 * @property Carbon|null $date_dispatched
 * @property Carbon|null $etd The first one given. Later changes go to latest_etd.
 * @property Carbon|null $eta_port The first one given. Later changes go to latest_eta_port.
 * @property Carbon|null $latest_etd
 * @property Carbon|null $latest_eta_port
 * @property Carbon|null $atd
 * @property Carbon|null $ata_port
 * @property Carbon|null $discharged_date
 * @property Carbon|null $delivered_date
 * @property string|null $remarks
 * @property string|null $notes
 * @property Carbon|null $cv_approved_at When its CV Ref. was accepted next to the same one in its month.
 * @property int $version Goes up with every save, to catch two people saving at once.
 */
#[Fillable([
    'monitoring_period_id', 'shipping_line_id', 'cv_ref', 'first_leg_sd_ref', 'sd_ref', 'booking_no', 'vessel', 'shipment_mode_id',
    'booking_date', 'etd', 'eta_port', 'latest_etd', 'latest_eta_port', 'atd', 'notes',
    'trucker_id', 'plate_number', 'warehouse_status_id', 'dispatch_schedule', 'call_time_from', 'call_time_to',
    'date_dispatched', 'remarks', 'dispatch_remarks', 'ata_port', 'discharged_date', 'delivered_date',
])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use HasFactory, LimitedToBranch;

    use RecordsHistory {
        buildChanges as private buildFieldChanges;
    }

    /**
     * What Luzon enters with shipments.manage.
     */
    private const array SHIPMENT_FIELDS = [
        'month', 'shipping_line_id', 'cv_ref', 'first_leg_sd_ref', 'sd_ref', 'booking_no', 'vessel', 'shipment_mode_id',
        'booking_date', 'etd', 'eta_port', 'latest_etd', 'latest_eta_port', 'atd', 'notes',
    ];

    /**
     * What Luzon enters with dispatch.manage. The remarks also need remarks.view.
     */
    public const array DISPATCH_FIELDS = [
        'trucker_id', 'plate_number', 'warehouse_status_id', 'dispatch_schedule', 'call_time_from', 'call_time_to',
        'date_dispatched', 'remarks', 'dispatch_remarks',
    ];

    /**
     * What only the dispatch plan shows, such as the URGENT of a toller.
     */
    public const array DISPATCH_PLAN_ONLY = ['dispatch_remarks'];

    /**
     * What the branch enters. Changing a saved one needs arrivals.correct and a
     * reason.
     */
    public const array ARRIVAL_FIELDS = ['ata_port', 'discharged_date', 'delivered_date'];

    /**
     * Never change after the first save. Updates go to the latest dates.
     */
    private const array ORIGINAL_FIELDS = ['etd', 'eta_port'];

    /**
     * Why a branch date is being corrected. Saved with the change in the history.
     */
    public ?string $correctionReason = null;

    protected static function booted(): void
    {
        // An approval is for one CV in one month, so another one needs a new review.
        static::updating(function (Shipment $shipment): void {
            if ($shipment->isDirty(['cv_ref_clean', 'monitoring_period_id'])) {
                $shipment->cv_approved_at = null;
            }
        });
    }

    /**
     * A container number without spaces and hyphens, to compare and search with.
     */
    public static function cleanCvRef(?string $cvRef): string
    {
        return Str::upper((string) preg_replace('/[\s-]+/u', '', (string) $cvRef));
    }

    /**
     * @return BelongsTo<MonitoringPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(MonitoringPeriod::class, 'monitoring_period_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<ShippingLine, $this>
     */
    public function shippingLine(): BelongsTo
    {
        return $this->belongsTo(ShippingLine::class);
    }

    /**
     * @return BelongsTo<Trucker, $this>
     */
    public function trucker(): BelongsTo
    {
        return $this->belongsTo(Trucker::class);
    }

    /**
     * @return BelongsTo<ShipmentMode, $this>
     */
    public function shipmentMode(): BelongsTo
    {
        return $this->belongsTo(ShipmentMode::class);
    }

    /**
     * @return BelongsTo<WarehouseStatus, $this>
     */
    public function warehouseStatus(): BelongsTo
    {
        return $this->belongsTo(WarehouseStatus::class);
    }

    /**
     * @return BelongsTo<PierStatus, $this>
     */
    public function pierStatus(): BelongsTo
    {
        return $this->belongsTo(PierStatus::class);
    }

    /**
     * @return BelongsTo<OverallStatus, $this>
     */
    public function overallStatus(): BelongsTo
    {
        return $this->belongsTo(OverallStatus::class);
    }

    /**
     * @return HasMany<ShipmentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(ShipmentAllocation::class)->orderBy('id');
    }

    /**
     * @return HasMany<ShipmentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderByDesc('id');
    }

    /**
     * The trips of one month, and no other. Those of an earlier month that go on
     * are in scopeCarriedInto().
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeInMonth(Builder $query, string $month): void
    {
        $query->whereRelation('period', 'month', $month);
    }

    /**
     * Trips of an earlier month that were not delivered yet when this month
     * started.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeCarriedInto(Builder $query, string $month): void
    {
        $query->whereRelation('period', 'month', '<', $month)
            ->where(fn (Builder $query) => $query
                ->whereNull('delivered_date')
                ->orWhere('delivered_date', '>=', "{$month}-01"));
    }

    /**
     * The trips of one month with the same CV Ref., this one included. The same
     * container can only come back in another month.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeWithSameCvAs(Builder $query, self $shipment): void
    {
        $query->whereNotNull('cv_ref_clean')
            ->where('cv_ref_clean', $shipment->cv_ref_clean)
            ->where('monitoring_period_id', $shipment->monitoring_period_id);
    }

    /**
     * Trips with the same CV Ref. as another one of their month, until someone
     * approved it. The branches do not enter CVs, so they do not review them.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeWithCvToReview(Builder $query, User $user): void
    {
        if (self::isBranchView($user)) {
            $query->whereKey([]);

            return;
        }

        $query->whereExists(fn (QueryBuilder $query) => $query
            ->from('shipments as others')
            ->whereColumn('others.cv_ref_clean', 'shipments.cv_ref_clean')
            ->whereColumn('others.monitoring_period_id', 'shipments.monitoring_period_id')
            ->whereColumn('others.id', '<>', 'shipments.id')
            ->unless($user->can(PermissionName::ViewAllBranches), fn (QueryBuilder $query) => $query
                ->whereColumn('others.branch_id', 'shipments.branch_id'))
            ->where(fn (QueryBuilder $query) => $query
                ->whereNull('shipments.cv_approved_at')
                ->orWhereNull('others.cv_approved_at')));
    }

    /**
     * The trips behind one number of the dashboard.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeInFigure(Builder $query, TripFigure $figure): void
    {
        $query->whereRaw($figure->condition());
    }

    /**
     * The dashboard counts a trip once, under the plant and destination of its
     * primary STO. Blank lists mean all.
     *
     * @param  Builder<Shipment>  $query
     * @param  list<int>  $plantIds
     * @param  list<int>  $destinationIds
     */
    public function scopeCountedUnder(Builder $query, array $plantIds, array $destinationIds): void
    {
        $query->whereHas('allocations', fn (Builder $query) => $query
            ->where('load_type', LoadType::Primary)
            ->whereHas('item.dr.sto', fn (Builder $query) => $query
                ->when($plantIds !== [], fn (Builder $query) => $query->whereIn('source_plant_id', $plantIds))
                ->when($destinationIds !== [], fn (Builder $query) => $query->whereIn('destination_id', $destinationIds))));
    }

    /**
     * The dispatch plan of one day. A trip that left without a schedule is
     * listed on the day it left.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeDispatchOn(Builder $query, string $date): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereDate('dispatch_schedule', $date)
            ->orWhere(fn (Builder $query) => $query->whereNull('dispatch_schedule')->whereDate('date_dispatched', $date)));
    }

    /**
     * Trips that should have left before today.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeLateToDispatch(Builder $query): void
    {
        $query->whereDate('dispatch_schedule', '<', today())->whereNull('date_dispatched');
    }

    /**
     * Trips that left the origin port and still need a date from the branch.
     *
     * @param  Builder<Shipment>  $query
     * @param  string|null  $field  Only those that need this date next.
     */
    public function scopeWaitingForArrival(Builder $query, ?string $field = null): void
    {
        $query->whereNotNull('atd')->whereNull('delivered_date');

        if ($field === null) {
            return;
        }

        $query->whereNull($field);

        foreach (array_slice(self::ARRIVAL_FIELDS, 0, (int) array_search($field, self::ARRIVAL_FIELDS, true)) as $earlier) {
            $query->whereNotNull($earlier);
        }
    }

    /**
     * The date the branch enters next, or null when it cannot enter one yet or
     * the trip is delivered.
     */
    public function nextArrivalField(): ?string
    {
        if ($this->atd === null) {
            return null;
        }

        return array_find(self::ARRIVAL_FIELDS, fn (string $field): bool => $this->getAttribute($field) === null);
    }

    /**
     * Search by CV Ref., vessel, plate or booking number.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeSearchDetails(Builder $query, string $search): void
    {
        $cvRef = self::cleanCvRef($search);

        $query->where(fn (Builder $query) => $query
            ->whereAny(['vessel', 'plate_number', 'booking_no'], 'like', '%'.addcslashes($search, '%_\\').'%')
            ->when($cvRef !== '', fn (Builder $query) => $query
                ->orWhereLike('cv_ref_clean', '%'.addcslashes($cvRef, '%_\\').'%')));
    }

    /**
     * Search by the details above, or by what is loaded: STO #, DR # or item.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        // Two lists put together. As one OR, the database looks into every trip
        // apart, which is slow with many trips.
        $found = self::query()->select('id')->searchDetails($search)
            ->union(ShipmentAllocation::query()->select('shipment_id')
                ->whereIn('sto_item_id', StoItem::query()->select('id')->search($search)));

        $query->whereIn('shipments.id', DB::query()->select('id')->fromSub($found, 'found_trips'));
    }

    /**
     * Whether this user looks at trips as a branch, and not as Luzon.
     */
    public static function isBranchView(User $user): bool
    {
        return $user->can(PermissionName::UpdateArrivals) && ! $user->can(PermissionName::ViewAllBranches);
    }

    /**
     * The trips someone still has to do something for. Says the same as
     * actionNeeded(), and includes the CVs to review.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeNeedingAction(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereNotNull('ata_port')->whereNull('delivered_date'))
            ->unless(self::isBranchView($user), fn (Builder $query) => $query
                ->orWhereNull('date_dispatched')
                ->orWhere(fn (Builder $query) => $query->withCvToReview($user))
                ->orWhereHas('allocations.item.dr', fn (Builder $query) => $query->whereNull('dr_number'))));
    }

    public function actionNeeded(User $user): ?string
    {
        $isBranch = self::isBranchView($user);

        return match (true) {
            $this->date_dispatched === null => $isBranch ? null : 'Needs truck and container',
            $this->ata_port !== null && $this->discharged_date === null => $isBranch
                ? 'Needs discharged date'
                : 'Waiting for branch: discharged date',
            $this->discharged_date !== null && $this->delivered_date === null => $isBranch
                ? 'Confirm delivery'
                : 'Waiting for branch: delivery',
            ! $isBranch && $this->allocations->contains(
                fn (ShipmentAllocation $allocation): bool => $allocation->item?->dr?->dr_number === null,
            ) => 'DR to follow',
            default => null,
        };
    }

    /**
     * A delivered trip is done, so its load and details stay as they are. Only
     * the branch dates can still be corrected.
     */
    public function isLockedFor(User $user): bool
    {
        return $this->delivered_date !== null && ! $user->can(PermissionName::ManageDelivered);
    }

    /**
     * The trips and quantities of a closed month stay as they are. Its dates and
     * details can still be saved, because an unfinished trip goes on.
     */
    public function isInClosedMonth(): bool
    {
        return $this->period?->closed_at !== null;
    }

    /**
     * The fields this user may not see at all.
     *
     * @return list<string>
     */
    public static function hiddenFields(User $user): array
    {
        return $user->can(PermissionName::ViewRemarks) ? [] : ['remarks', 'dispatch_remarks'];
    }

    /**
     * The fields this user may change now, given the permissions and what is
     * already saved.
     *
     * @return list<string>
     */
    public function editableFields(User $user): array
    {
        $isOpen = fn (string $field): bool => $this->getAttribute($field) === null;
        $isLocked = $this->isLockedFor($user);

        return [
            ...(! $isLocked && $user->can(PermissionName::ManageShipments)
                ? array_diff(self::SHIPMENT_FIELDS, array_filter(self::ORIGINAL_FIELDS, fn (string $field): bool => ! $isOpen($field)), $this->isInClosedMonth() ? ['month'] : [])
                : []),
            ...(! $isLocked && $user->can(PermissionName::ManageDispatch) ? array_diff(self::DISPATCH_FIELDS, self::hiddenFields($user)) : []),
            ...array_filter(self::ARRIVAL_FIELDS, fn (string $field): bool => $user->can(
                $isOpen($field) ? PermissionName::UpdateArrivals : PermissionName::CorrectArrivals,
            )),
        ];
    }

    public function historyLabel(): string
    {
        return "Trip {$this->id}".($this->cv_ref === null ? '' : ", {$this->cv_ref}");
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function cvRef(): Attribute
    {
        return Attribute::set(fn (?string $value): array => [
            'cv_ref' => $value,
            'cv_ref_clean' => self::cleanCvRef($value) ?: null,
        ]);
    }

    /**
     * @return list<string>
     */
    protected function historyAttributes(): array
    {
        return [
            'period.month', 'overallStatus.name', 'pierStatus.name', 'warehouseStatus.name', 'shippingLine.name',
            'trucker.name', 'shipmentMode.name', 'cv_approved_at',
            ...array_values(array_filter(
                $this->getFillable(),
                fn (string $field): bool => ! str_ends_with($field, '_id'),
            )),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function buildChanges(string $processingEvent): array
    {
        $changes = $this->buildFieldChanges($processingEvent);

        if ($this->correctionReason !== null) {
            $changes['attributes']['correction_reason'] = $this->correctionReason;
        }

        return $changes;
    }

    protected function limitToBranch(Builder $query, int $branchId): void
    {
        $query->where('branch_id', $branchId);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Forms send it as text, and the status rules compare it as a number.
            'warehouse_status_id' => 'integer',
            'booking_date' => 'date',
            'dispatch_schedule' => 'date',
            'date_dispatched' => 'date',
            'etd' => 'date',
            'eta_port' => 'date',
            'latest_etd' => 'date',
            'latest_eta_port' => 'date',
            'atd' => 'date',
            'ata_port' => 'date',
            'discharged_date' => 'date',
            'delivered_date' => 'date',
            'cv_approved_at' => 'datetime',
        ];
    }
}
