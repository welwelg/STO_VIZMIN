<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ListNotifications;
use App\Http\Requests\SeeNotificationsRequest;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The bell at the top of every page.
 */
class NotificationController extends Controller
{
    public function index(Request $request, ListNotifications $listNotifications): JsonResponse
    {
        Gate::authorize('viewAny', Shipment::class);

        return response()->json($listNotifications->handle($request->user()));
    }

    /**
     * Everything up to the newest one on the screen is seen. What came in after
     * that stays new.
     */
    public function update(SeeNotificationsRequest $request, ListNotifications $listNotifications): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Another tab can be further already. The account itself did not change.
        User::query()->whereKey($user->id)
            ->where('seen_event_id', '<', $request->integer('latest_id'))
            ->toBase()
            ->update(['seen_event_id' => $request->integer('latest_id')]);

        return response()->json(['unread' => $listNotifications->countUnread($user->refresh())]);
    }
}
