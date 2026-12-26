<?php

namespace App\Actions\Replens;

use App\Enums\WarehouseStatusCode;
use App\Models\MasterRecord;
use App\Models\ShipmentMode;
use App\Models\ShippingLine;
use App\Models\Trucker;
use App\Models\WarehouseStatus;
use Illuminate\Support\Str;

/**
 * Reads what a loading plan of a toller already says about one container, such
 * as its trucker, plate and call time. What is unclear stays blank, with a
 * warning.
 *
 * @phpstan-import-type ReplenRow from ReadReplenFile
 *
 * @phpstan-type ContainerDetails array{
 *     shipping_line_id?: int, trucker_id?: int, shipment_mode_id?: int, warehouse_status_id?: int,
 *     plate_number?: string, booking_date?: string, call_time_from?: string, call_time_to?: string,
 *     dispatch_remarks?: string
 * }
 */
class ReadContainerDetails
{
    /** @var array<class-string<MasterRecord>, array<string, int>> */
    private array $records = [];

    /** @var list<string> */
    private array $warnings = [];

    /**
     * @param  list<ReplenRow>  $rows  The items of the container.
     * @return array{details: ContainerDetails, warnings: list<string>}
     */
    public function handle(array $rows): array
    {
        $this->warnings = [];

        [$line, $trucker] = $this->lineAndTrucker($this->only($rows, 'shippingLine', __('shipping line')));
        [$from, $to] = $this->callTime($this->only($rows, 'callTime', __('call time')));

        return [
            'details' => array_filter([
                'shipping_line_id' => $line,
                'trucker_id' => $trucker,
                'shipment_mode_id' => $this->mode($this->only($rows, 'mode', __('shipment mode'))),
                'warehouse_status_id' => $this->status($this->only($rows, 'status', __('status at warehouse'))),
                'plate_number' => $this->plate($this->only($rows, 'plate', __('plate #'))),
                'booking_date' => $this->only($rows, 'booking', __('booking date')),
                'call_time_from' => $from,
                'call_time_to' => $to,
            ], fn (int|string|null $value): bool => $value !== null),
            'warnings' => $this->warnings,
        ];
    }

    /**
     * What all items of the container say. It has only one of each.
     *
     * @param  list<ReplenRow>  $rows
     * @param  'shippingLine'|'callTime'|'mode'|'status'|'plate'|'booking'  $field
     */
    private function only(array $rows, string $field, string $noun): ?string
    {
        $values = array_values(array_unique(array_filter(array_column($rows, $field))));

        if (count($values) > 1) {
            $this->warnings[] = __('This container has more than one :noun, so it stays blank.', ['noun' => $noun]);
        }

        return count($values) === 1 ? $values[0] : null;
    }

    /**
     * "2GO/RNE" is the shipping line 2GO with the trucker RNE.
     *
     * @return array{int|null, int|null}
     */
    private function lineAndTrucker(?string $written): array
    {
        if ($written === null) {
            return [null, null];
        }

        $names = array_pad(explode('/', $written, 2), 2, null);
        $line = $this->find(ShippingLine::class, (string) $names[0]);
        $trucker = $names[1] === null ? null : $this->find(Trucker::class, $names[1]);

        if ($line === null || ($names[1] !== null && $trucker === null)) {
            $this->warnings[] = __('":written" is not a shipping line and trucker in Master data, so it is kept as a note.', ['written' => $written]);
        }

        return [$line, $trucker];
    }

    private function mode(?string $written): ?int
    {
        $mode = $written === null ? null : $this->find(ShipmentMode::class, $written);

        if ($written !== null && $mode === null) {
            $this->warnings[] = __('":written" is not a shipment mode in Master data, so it stays blank.', ['written' => $written]);
        }

        return $mode;
    }

    /**
     * Dispatched needs its date, which the file does not have.
     */
    private function status(?string $written): ?int
    {
        $status = $written === null ? null : $this->find(WarehouseStatus::class, $written);

        if ($written === null || ($status !== null && $status !== $this->find(WarehouseStatus::class, WarehouseStatusCode::Dispatched->value))) {
            return $status;
        }

        $this->warnings[] = $status === null
            ? __('":written" is not a status at warehouse, so the container starts as newly booked.', ['written' => $written])
            : __('The file says :written. The container starts as newly booked, until you enter its date dispatched on the dispatch plan.', ['written' => $written]);

        return null;
    }

    private function plate(?string $written): ?string
    {
        $plate = Str::squish((string) $written);

        if (Str::length($plate) > 50) {
            $this->warnings[] = __('The plate # is too long, so it stays blank.');

            return null;
        }

        return $plate === '' ? null : $plate;
    }

    /**
     * "0700H-1000H" is from 07:00 to 10:00.
     *
     * @return array{string|null, string|null}
     */
    private function callTime(?string $written): array
    {
        if ($written === null) {
            return [null, null];
        }

        $times = array_map($this->time(...), preg_split('/\s*(?:-|–|\bto\b)\s*/iu', $written) ?: []);

        if (count($times) > 2 || in_array(null, $times, true)) {
            $this->warnings[] = __('The call time ":written" could not be read, so it stays blank.', ['written' => $written]);

            return [null, null];
        }

        return [$times[0] ?? null, $times[1] ?? null];
    }

    private function time(string $written): ?string
    {
        if (preg_match('/^(\d{1,2}):?(\d{2})\s*(am|pm|h|hrs?)?\.?$/i', trim($written), $parts) !== 1) {
            return null;
        }

        $hour = (int) $parts[1];
        $half = Str::lower($parts[3] ?? '');

        if (in_array($half, ['am', 'pm'], true)) {
            $hour = $hour >= 1 && $hour <= 12 ? $hour % 12 + ($half === 'pm' ? 12 : 0) : 24;
        }

        return $hour < 24 && (int) $parts[2] < 60 ? sprintf('%02d:%s', $hour, $parts[2]) : null;
    }

    /**
     * @param  class-string<MasterRecord>  $list
     */
    private function find(string $list, string $written): ?int
    {
        if (! isset($this->records[$list])) {
            $this->records[$list] = [];

            foreach ($list::query()->where('is_active', true)->get() as $record) {
                foreach (array_filter([$record->getAttribute('code'), $record->getAttribute('name')]) as $name) {
                    $this->records[$list][MasterRecord::fileKey((string) $name)] = $record->id;
                }
            }
        }

        return $this->records[$list][MasterRecord::fileKey($written)] ?? null;
    }
}
