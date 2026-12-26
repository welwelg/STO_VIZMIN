<?php

namespace App\Actions\Shipments;

use App\Events\ShipmentChanged;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateTrips
{
    public function __construct(private UpdateShipment $updateShipment) {}

    /**
     * Give several trips the same details. All of them are saved, or none.
     *
     * @param  array<int, int>  $versions  The version the user saw, by trip ID.
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function handle(array $versions, array $attributes, User $user): void
    {
        DB::transaction(function () use ($versions, $attributes, $user): void {
            $trips = Shipment::query()->visibleTo($user)->whereKey(array_keys($versions))->orderBy('id')->get();

            if ($trips->count() !== count($versions)) {
                throw ValidationException::withMessages([
                    'trips' => __('Some of these containers are no longer in the list. Check it, then select them again.'),
                ]);
            }

            $this->checkEditable($trips, $versions, array_keys($attributes), $user);

            $changed = $trips->filter(function (Shipment $trip) use ($versions, $attributes, $user): bool {
                try {
                    return $this->updateShipment->save($trip, $versions[$trip->id], $attributes, null, $user);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages($this->named($trip, $exception));
                }
            });

            // One message for each branch, because a save waits for it.
            foreach ($changed->groupBy('branch_id') as $ofBranch) {
                broadcast(new ShipmentChanged(...$ofBranch->values()->all()))->toOthers();
            }
        });
    }

    /**
     * Name every trip that cannot take these details, so the user can untick
     * them at once. A trip that changed in the meantime is stopped when saved.
     *
     * @param  Collection<int, Shipment>  $trips
     * @param  array<int, int>  $versions
     * @param  list<string>  $fields
     *
     * @throws ValidationException
     */
    private function checkEditable(Collection $trips, array $versions, array $fields, User $user): void
    {
        $blocked = [];

        foreach ($trips->filter(fn (Shipment $trip): bool => $trip->version === $versions[$trip->id]) as $trip) {
            if ($trip->isLockedFor($user)) {
                $blocked['trips'][] = $trip->historyLabel();

                continue;
            }

            foreach (array_diff($fields, $trip->editableFields($user)) as $field) {
                $blocked[$field][] = $trip->historyLabel();
            }
        }

        if ($blocked === []) {
            return;
        }

        $messages = [];

        foreach ($blocked as $field => $labels) {
            $names = ['trips' => implode('; ', $labels)];
            $messages[$field] = $field === 'trips'
                ? __('Already delivered, so the details are locked: :trips.', $names)
                : __('The first date is already saved and cannot change: :trips. Use the latest date for these.', $names);
        }

        throw ValidationException::withMessages($messages);
    }

    /**
     * The messages, each with the trip it is about.
     *
     * @return array<string, list<string>>
     */
    private function named(Shipment $trip, ValidationException $exception): array
    {
        $messages = [];

        foreach ($exception->errors() as $field => $errors) {
            $messages[$field === 'version' ? 'trips' : $field] = array_map(
                fn (string $error): string => "{$trip->historyLabel()}: {$error}",
                array_values($errors),
            );
        }

        return $messages;
    }
}
