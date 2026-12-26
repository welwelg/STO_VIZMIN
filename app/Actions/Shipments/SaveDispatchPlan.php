<?php

namespace App\Actions\Shipments;

use App\Actions\Stos\SaveSto;
use App\Models\Shipment;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves what the user changed on the dispatch plan: each trip and STO with its
 * own details. All of it is saved, or nothing.
 *
 * @phpstan-type Change array{version: int, details: array<string, mixed>}
 */
class SaveDispatchPlan
{
    public function __construct(
        private SaveSto $saveSto,
        private UpdateShipment $updateShipment,
    ) {}

    /**
     * @param  Collection<int, Shipment>  $trips  By ID.
     * @param  array<int, Change>  $tripChanges  By trip ID.
     * @param  Collection<int, Sto>  $stos  By ID.
     * @param  array<int, Change>  $stoChanges  By STO ID.
     *
     * @throws ValidationException With the fields named as in the request.
     */
    public function handle(Collection $trips, array $tripChanges, Collection $stos, array $stoChanges, User $user): void
    {
        // Two people saving at once then wait for each other in the same order.
        ksort($tripChanges);
        ksort($stoChanges);

        DB::transaction(function () use ($trips, $tripChanges, $stos, $stoChanges, $user): void {
            $errors = [];
            $changed = [];

            foreach ($stoChanges as $id => ['version' => $version, 'details' => $details]) {
                try {
                    $this->saveSto->handle($stos->get($id), $details, null, $version);
                } catch (ValidationException $exception) {
                    $errors += $this->named("stos.{$id}", $exception->errors());
                }
            }

            foreach ($tripChanges as $id => ['version' => $version, 'details' => $details]) {
                $trip = $trips->get($id);

                try {
                    $this->checkEditable($trip, $version, array_keys($details), $user);

                    if ($this->updateShipment->save($trip, $version, $details, null, $user)) {
                        $changed[] = $trip;
                    }
                } catch (ValidationException $exception) {
                    $errors += $this->named("trips.{$id}", $exception->errors());
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $this->updateShipment->announce(collect($changed));
        });
    }

    /**
     * A trip that changed in the meantime is stopped when it is saved.
     *
     * @param  list<string>  $fields
     *
     * @throws ValidationException
     */
    private function checkEditable(Shipment $trip, int $version, array $fields, User $user): void
    {
        $blocked = array_diff($fields, $trip->editableFields($user));

        if ($trip->version !== $version || $blocked === []) {
            return;
        }

        throw ValidationException::withMessages(array_fill_keys($blocked, $trip->isLockedFor($user)
            ? __('This container is already delivered, so its details are locked.')
            : __('The first date is already saved and cannot change. Use the latest date.')));
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return array<string, list<string>>
     */
    private function named(string $record, array $errors): array
    {
        $named = [];

        foreach ($errors as $field => $messages) {
            $named[$field === 'version' ? "{$record}.version" : "{$record}.details.{$field}"] = $messages;
        }

        return $named;
    }
}
