<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ShipmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::ViewShipments);
    }

    /**
     * A trip of another branch looks as if it does not exist.
     */
    public function view(User $user, Shipment $shipment): Response
    {
        return $user->can(PermissionName::ViewShipments) && $shipment->isVisibleTo($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::ManageShipments);
    }

    /**
     * Open the page where a branch enters its dates.
     */
    public function enterArrivals(User $user): bool
    {
        return $this->viewAny($user) && $user->can(PermissionName::UpdateArrivals);
    }

    /**
     * Change some of the fields. UpdateShipmentRequest checks which ones.
     */
    public function update(User $user, Shipment $shipment): Response
    {
        return $this->whenVisible($user, $shipment, $shipment->editableFields($user) !== []);
    }

    /**
     * Change what is loaded, or delete the trip. Not in a closed month.
     */
    public function manage(User $user, Shipment $shipment): Response
    {
        return $this->whenVisible($user, $shipment, $user->can(PermissionName::ManageShipments)
            && ! $shipment->isLockedFor($user)
            && ! $shipment->isInClosedMonth());
    }

    /**
     * Accept the same CV Ref. on more than one trip of a month. It changes
     * nothing on the trip, so a delivered one can be reviewed too.
     */
    public function reviewCv(User $user, Shipment $shipment): Response
    {
        return $this->whenVisible($user, $shipment, $user->can(PermissionName::ManageShipments));
    }

    private function whenVisible(User $user, Shipment $shipment, bool $allowed): Response
    {
        $view = $this->view($user, $shipment);

        if ($view->denied()) {
            return $view;
        }

        return $allowed ? Response::allow() : Response::deny();
    }
}
