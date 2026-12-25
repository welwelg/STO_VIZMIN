<?php

namespace App\Actions\Shipments;

use App\Models\Shipment;
use Illuminate\Validation\ValidationException;

/**
 * The order of the dates of a trip. The screens and the import of old data
 * follow the same rule.
 */
class CheckMovements
{
    /**
     * The movements of a trip in order. Each needs the one before it.
     */
    public const array MOVEMENTS = [
        'date_dispatched' => 'date dispatched',
        'atd' => 'ATD',
        'ata_port' => 'ATA port',
        'discharged_date' => 'discharged date',
        'delivered_date' => 'delivered date',
    ];

    /**
     * Each date needs the one before it, and cannot be earlier than it.
     * The same day is allowed.
     *
     * @throws ValidationException
     */
    public function handle(Shipment $shipment): void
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
}
