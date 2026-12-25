<?php

namespace App\Actions\Shipments;

use App\Events\ShipmentChanged;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Accepts that several containers of one month have the same CV Ref., so the
 * warning goes away. It comes back when another one joins them.
 */
class ApproveSameCv
{
    public function __construct(private RecordShipmentEvent $recordEvent) {}

    /**
     * @param  list<int>  $reviewedIds  The containers the user saw, this one included.
     *
     * @throws ValidationException
     */
    public function handle(Shipment $shipment, array $reviewedIds, User $user): void
    {
        DB::transaction(function () use ($shipment, $reviewedIds, $user): void {
            $trips = Shipment::query()->visibleTo($user)->withSameCvAs($shipment)->orderBy('id')->lockForUpdate()->get();

            sort($reviewedIds);

            if ($trips->count() < 2 || $trips->modelKeys() !== $reviewedIds) {
                throw ValidationException::withMessages([
                    'containers' => __('The containers with this CV changed. Check the list, then approve again.'),
                ]);
            }

            foreach ($trips->whereNull('cv_approved_at') as $trip) {
                $trip->forceFill(['cv_approved_at' => now()])->save();

                $this->recordEvent->handle($trip, $user, __('Same CV as :trips reviewed and approved', [
                    'trips' => $trips->except([$trip->id])->map(fn (Shipment $other): string => "Trip {$other->id}")->implode(', '),
                ]));

                broadcast(new ShipmentChanged($trip))->toOthers();
            }
        });
    }
}
