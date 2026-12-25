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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateShipment
{
    /**
     * The movements of a trip in order. Each needs the one before it.
     */
    private const array MOVEMENTS = [
        'date_dispatched' => 'date dispatched',
        'atd' => 'ATD',
        'ata_port' => 'ATA port',
        'discharged_date' => 'discharged date',
        'delivered_date' => 'delivered date',
    ];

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
            $shipment = $this->lockShipment->handle($shipment, $version);
            $shipment->fill(Arr::except($attributes, 'month'));

            if (isset($attributes['month'])) {
                $shipment->monitoring_period_id = MonitoringPeriod::forMonth($attributes['month'])->id;
            }

            $this->matchDispatchDateAndStatus($shipment);
            $this->checkMovements($shipment);
            $this->setStatus->handle($shipment);

            // Only the version is new, so there is nothing to save.
            if (array_keys($shipment->getDirty()) === ['version']) {
                return;
            }

            $shipment->correctionReason = $reason;
            $events = $this->describeChanges($shipment, $reason);
            $shipment->save();

            foreach ($events as $event) {
                $this->recordEvent->handle($shipment, $user, $event);
            }

            broadcast(new ShipmentChanged($shipment))->toOthers();
        });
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
     * Each date needs the one before it, and cannot be earlier than it.
     * The same day is allowed.
     */
    private function checkMovements(Shipment $shipment): void
    {
        $fields = array_keys(self::MOVEMENTS);

        foreach (array_slice($fields, 1) as $position => $field) {
            $previous = $fields[$position];

            if ($shipment->getAttribute($field) === null) {
                continue;
            }

            $names = ['date' => self::MOVEMENTS[$field], 'previous' => self::MOVEMENTS[$previous]];

            if ($shipment->getAttribute($previous) === null) {
                $this->reject($shipment, $previous, $field, $shipment->isDirty($field)
                    ? __('Enter the :previous first.', $names)
                    : __('Clear the :date first.', $names));
            }

            if ($shipment->getAttribute($field) < $shipment->getAttribute($previous)) {
                $this->reject($shipment, $previous, $field, __('The :date cannot be earlier than the :previous.', $names));
            }
        }
    }

    /**
     * Show the message at the field the user changed.
     */
    private function reject(Shipment $shipment, string $previous, string $field, string $message): never
    {
        $changed = match (true) {
            $shipment->isDirty($field) => $field,
            $previous === 'date_dispatched' && $shipment->isDirty('warehouse_status_id') && $shipment->date_dispatched === null => 'warehouse_status_id',
            default => $previous,
        };

        throw ValidationException::withMessages([$changed => $message]);
    }

    /**
     * @return list<string>
     */
    private function describeChanges(Shipment $shipment, ?string $reason): array
    {
        $events = [];

        foreach ([...self::MOVEMENTS, ...self::SCHEDULES] as $field => $name) {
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
