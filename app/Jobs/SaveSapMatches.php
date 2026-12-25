<?php

namespace App\Jobs;

use App\Actions\Sap\ConfirmSapTrip;
use App\Actions\Sap\RecheckSapRows;
use App\Enums\SapImportStatus;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Facades\Activity;
use Throwable;

/**
 * Saves the clear matches of a SAP file, trip by trip. When it stops halfway,
 * the saved trips stay saved and the others can be confirmed again.
 */
class SaveSapMatches implements ShouldQueue
{
    use Queueable;

    /** After this many seconds, a new job goes on with the next trip. */
    private const int SECONDS_AT_A_TIME = 200;

    public int $tries = 1;

    /** Must stay below retry_after in config/queue.php. */
    public int $timeout = 300;

    public bool $failOnTimeout = true;

    public bool $deleteWhenMissingModels = true;

    /**
     * @param  int  $lastTripId  The trips up to this one were done by an earlier job.
     */
    public function __construct(public SapImport $sapImport, public User $user, public int $lastTripId = 0) {}

    public function handle(ConfirmSapTrip $confirmTrip, RecheckSapRows $recheckRows): void
    {
        // There is no login in the queue, and the history must name the user.
        $isDone = Activity::defaultCauser($this->user, fn (): bool => $this->save($confirmTrip));

        if (! $isDone) {
            return;
        }

        $recheckRows->handle($this->sapImport);
        $this->sapImport->update(['status' => SapImportStatus::Ready, 'finished_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->sapImport->update([
            'status' => SapImportStatus::Ready,
            'error' => __('Saving stopped before the end. What was saved is marked as saved. Confirm again for the rest.'),
        ]);
    }

    /**
     * @return bool Whether every trip had its turn.
     */
    private function save(ConfirmSapTrip $confirmTrip): bool
    {
        $startedAt = now();
        $trips = SapImportRow::query()
            ->whereBelongsTo($this->sapImport, 'import')
            ->clear()
            ->where('shipment_id', '>', $this->lastTripId)
            ->orderBy('shipment_id')
            ->orderBy('line')
            ->get()
            ->groupBy('shipment_id');

        foreach ($trips as $shipmentId => $rows) {
            if ($startedAt->diffInSeconds(now()) >= self::SECONDS_AT_A_TIME) {
                self::dispatch($this->sapImport, $this->user, $this->lastTripId);

                return false;
            }

            $this->lastTripId = (int) $shipmentId;
            $this->sapImport->rows_done += $rows->count();

            try {
                $this->sapImport->rows_changed += $rows->count() - $confirmTrip->handle($this->sapImport, $this->lastTripId, $rows, $this->user);
            } catch (ValidationException $exception) {
                // A rule of the STO or container stops it, so it stays open.
                $this->sapImport->error = Str::limit(trim($this->sapImport->error.' '.__('Container :trip was not saved: :reason', [
                    'trip' => $shipmentId,
                    'reason' => $exception->getMessage(),
                ])), 490);
            }

            $this->sapImport->save();
        }

        return true;
    }
}
