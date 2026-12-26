<?php

namespace App\Events;

use App\Models\Shipment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Tells open screens that trips changed. It only carries the trip numbers: each
 * screen then reloads its own data, which checks what the user may see.
 *
 * The trip is already saved when this is sent, so a live connection that is
 * down is reported and does not stop the user.
 */
class ShipmentChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use InteractsWithSockets;

    /** @var list<Shipment> */
    private readonly array $shipments;

    /**
     * @param  Shipment  ...$shipments  All of one branch, because the message goes to that branch.
     */
    public function __construct(Shipment ...$shipments)
    {
        $this->shipments = array_values($shipments);
    }

    /**
     * One channel for users who see all branches, and one for the trip's own
     * branch. See routes/channels.php for who may listen.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('shipments'),
            new PrivateChannel("shipments.branch.{$this->shipments[0]->branch_id}"),
        ];
    }

    /**
     * @return array{ids: list<int>}
     */
    public function broadcastWith(): array
    {
        return ['ids' => array_map(fn (Shipment $shipment): int => $shipment->id, $this->shipments)];
    }
}
