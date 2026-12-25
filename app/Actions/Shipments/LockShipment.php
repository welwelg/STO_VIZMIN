<?php

namespace App\Actions\Shipments;

use App\Models\Shipment;
use Illuminate\Validation\ValidationException;

class LockShipment
{
    /**
     * Get the trip as it is now and hold it until the transaction ends. Stops
     * the save when someone else changed it after the user opened it.
     *
     * @throws ValidationException
     */
    public function handle(Shipment $shipment, int $version): Shipment
    {
        $current = Shipment::query()->whereKey($shipment->getKey())->lockForUpdate()->firstOrFail();

        if ($current->version !== $version) {
            throw ValidationException::withMessages([
                'version' => __('Someone else changed this container first. The page now shows the latest version. Check it, then save again.'),
            ]);
        }

        $current->version++;

        return $current;
    }
}
