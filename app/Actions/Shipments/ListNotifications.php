<?php

namespace App\Actions\Shipments;

use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What other people did to the trips this user may see, for the bell. It reads
 * the timeline of the trips, so nothing is saved for each user except the last
 * step they have seen.
 *
 * @phpstan-type Notification array{shipmentId: int, title: string, changes: list<string>, user: string|null, time: string, isNew: bool}
 */
class ListNotifications
{
    private const int MAX_TRIPS = 15;

    /** Enough steps to find that many trips, without reading the whole timeline. */
    private const int MAX_EVENTS = 300;

    /** The bell shows 99+ long before this, also for who never opened it. */
    private const int MAX_UNREAD_EVENTS = 2000;

    /**
     * One line for each trip, with the latest save of it.
     *
     * @return array{unread: int, latestId: int, items: list<Notification>}
     */
    public function handle(User $user): array
    {
        $latest = $this->events($user)
            ->with('shipment:id,cv_ref')
            ->orderByDesc('id')
            ->limit(self::MAX_EVENTS)
            ->get();

        return [
            'unread' => $this->countUnread($user),
            'latestId' => (int) $latest->first()?->id,
            'items' => array_values($latest
                ->groupBy('shipment_id')
                ->take(self::MAX_TRIPS)
                ->map(fn (Collection $events): array => $this->notification($events, $user))
                ->all()),
        ];
    }

    /**
     * The number of trips with something new.
     */
    public function countUnread(User $user): int
    {
        return DB::query()
            ->fromSub($this->events($user)
                ->select('shipment_id')
                ->where('id', '>', $user->seen_event_id)
                ->orderByDesc('id')
                ->limit(self::MAX_UNREAD_EVENTS), 'latest')
            ->distinct()
            ->count('shipment_id');
    }

    /**
     * @return Builder<ShipmentEvent>
     */
    private function events(User $user): Builder
    {
        return ShipmentEvent::query()
            ->where(fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', '<>', $user->id))
            ->whereIn('shipment_id', Shipment::query()->visibleTo($user)->select('id'));
    }

    /**
     * @param  Collection<int, ShipmentEvent>  $events  Of one trip, the latest first.
     * @return Notification
     */
    private function notification(Collection $events, User $user): array
    {
        $newest = $events->firstOrFail();

        return [
            'shipmentId' => $newest->shipment_id,
            'title' => $newest->shipment->cv_ref ?? __('Trip :id, no CV yet', ['id' => $newest->shipment_id]),
            // One save can add several steps.
            'changes' => array_values($events
                ->filter(fn (ShipmentEvent $event): bool => $event->user_id === $newest->user_id && $event->created_at->equalTo($newest->created_at))
                ->reverse()
                ->map(fn (ShipmentEvent $event): string => $event->description)
                ->all()),
            'user' => $newest->user_name,
            'time' => $newest->created_at->diffForHumans(),
            'isNew' => $newest->id > $user->seen_event_id,
        ];
    }
}
