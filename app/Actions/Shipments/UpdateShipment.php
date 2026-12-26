<?php

namespace App\Actions\Shipments;

use App\Enums\WarehouseStatusCode;
use App\Events\ShipmentChanged;
use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use App\Models\Trucker;
use App\Models\User;
use App\Models\WarehouseStatus;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateShipment
{
    /**
     * Schedule changes that go in the timeline, next to the movements.
     */
    private const array SCHEDULES = [
        'dispatch_schedule' => 'dispatch schedule',
        'etd' => 'ETD',
        'eta_port' => 'ETA port',
        'latest_etd' => 'latest ETD',
        'latest_eta_port' => 'latest ETA port',
    ];

    public function __construct(
        private LockShipment $lockShipment,
        private HoldOpenMonth $holdOpenMonth,
        private CheckMovements $checkMovements,
        private SetShipmentStatus $setStatus,
        private RecordShipmentEvent $recordEvent,
    ) {}

    /**
     * Change some fields of a trip. This applies to every STO inside.
     *
     * @param  array<string, mixed>  $attributes  May include the month, such as "2026-12".
     * @param  string|null  $reason  Why a saved branch date is corrected.
     *
     * @throws ValidationException
     */
    public function handle(Shipment $shipment, int $version, array $attributes, ?string $reason, User $user): void
    {
        DB::transaction(function () use ($shipment, $version, $attributes, $reason, $user): void {
            if ($this->save($shipment, $version, $attributes, $reason, $user)) {
                broadcast(new ShipmentChanged($shipment))->toOthers();
            }
        });
    }

    /**
     * The same, without telling the open screens. Use announce() for that.
     * Returns whether something changed.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function save(Shipment $shipment, int $version, array $attributes, ?string $reason, User $user): bool
    {
        return DB::transaction(function () use ($shipment, $version, $attributes, $reason, $user): bool {
            $shipment = $this->lockShipment->handle($shipment, $version);
            $shipment->fill(Arr::except($attributes, 'month'));

            if (isset($attributes['month'])) {
                $shipment->monitoring_period_id = MonitoringPeriod::forMonth($attributes['month'])->id;
            }

            // Leaving a closed month changes its totals too, not only joining one.
            if ($shipment->isDirty('monitoring_period_id')) {
                $this->holdOpenMonth->handle($shipment->getOriginal('monitoring_period_id'), 'month');
                $this->holdOpenMonth->handle($shipment->monitoring_period_id, 'month');
            }

            $this->matchDispatchDateAndStatus($shipment);
            $this->checkMovements->handle($shipment);
            $this->setStatus->handle($shipment);

            // Only the version is new, so there is nothing to save.
            if (array_keys($shipment->getDirty()) === ['version']) {
                return false;
            }

            $shipment->correctionReason = $reason;
            $events = $this->describeChanges($shipment, $reason);
            $shipment->save();

            foreach ($events as $event) {
                $this->recordEvent->handle($shipment, $user, $event);
            }

            return true;
        });
    }

    /**
     * Tell the open screens about several trips. This is one message for each
     * branch, because a save waits for it.
     *
     * @param  Collection<int, Shipment>  $trips
     */
    public function announce(Collection $trips): void
    {
        foreach ($trips->groupBy('branch_id') as $ofBranch) {
            broadcast(new ShipmentChanged(...$ofBranch->values()->all()))->toOthers();
        }
    }

    /**
     * A trip is dispatched when it has a dispatched date, and only then. Saving
     * one of the two moves the other.
     */
    private function matchDispatchDateAndStatus(Shipment $shipment): void
    {
        $statusIds = WarehouseStatus::query()->whereNotNull('code')->pluck('id', 'code');
        $dispatched = $statusIds[WarehouseStatusCode::Dispatched->value];

        if ($shipment->isDirty('date_dispatched')) {
            if ($shipment->date_dispatched !== null) {
                $shipment->warehouse_status_id = $dispatched;
            } elseif ($shipment->warehouse_status_id === $dispatched) {
                $shipment->warehouse_status_id = $statusIds[WarehouseStatusCode::Onsite->value];
            }

            return;
        }

        if (! $shipment->isDirty('warehouse_status_id')) {
            return;
        }

        if ($shipment->warehouse_status_id !== $dispatched) {
            $shipment->date_dispatched = null;
        } elseif ($shipment->date_dispatched === null) {
            throw ValidationException::withMessages([
                'warehouse_status_id' => __('Enter the date dispatched. The status then changes by itself.'),
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function describeChanges(Shipment $shipment, ?string $reason): array
    {
        $events = [];

        foreach ([...CheckMovements::MOVEMENTS, ...self::SCHEDULES] as $field => $name) {
            if (! $shipment->isDirty($field)) {
                continue;
            }

            $events[] = $this->describeChange(
                ucfirst($name),
                $this->formatDate($shipment->getOriginal($field)),
                $this->formatDate($shipment->getAttribute($field)),
            ).($reason === null || ! in_array($field, Shipment::ARRIVAL_FIELDS, true) ? '' : ". Reason: {$reason}");
        }

        if ($shipment->isDirty('plate_number')) {
            $events[] = $this->describeChange('Plate #', $shipment->getOriginal('plate_number'), $shipment->plate_number);
        }

        if ($shipment->isDirty('trucker_id')) {
            $truckers = Trucker::query()->findMany(array_filter([$shipment->getOriginal('trucker_id'), $shipment->trucker_id]))->pluck('name', 'id');
            $events[] = $this->describeChange('Trucker', $truckers->get($shipment->getOriginal('trucker_id')), $truckers->get($shipment->trucker_id));
        }

        if ($shipment->isDirty('warehouse_status_id')) {
            $events[] = __('Status at warehouse: :name', [
                'name' => WarehouseStatus::query()->whereKey($shipment->warehouse_status_id)->value('name'),
            ]);
        }

        return $events;
    }

    private function describeChange(string $name, ?string $old, ?string $new): string
    {
        $values = ['name' => $name, 'old' => $old, 'new' => $new];

        return match (true) {
            $old === null => __(':name: :new', $values),
            $new === null => __(':name :old removed', $values),
            default => __(':name changed from :old to :new', $values),
        };
    }

    private function formatDate(mixed $date): ?string
    {
        return $date === null ? null : Carbon::parse($date)->format('M j, Y');
    }
}
