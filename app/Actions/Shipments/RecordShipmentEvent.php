<?php

namespace App\Actions\Shipments;

use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Str;

class RecordShipmentEvent
{
    /**
     * Add a step to the timeline of a trip.
     */
    public function handle(Shipment $shipment, User $user, string $description): void
    {
        $shipment->events()->create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'description' => Str::limit($description, 490),
        ]);
    }
}
