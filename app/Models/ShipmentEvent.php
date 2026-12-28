<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One step in the timeline of a trip, such as a departure or a new schedule.
 *
 * @property int $id
 * @property int $shipment_id
 * @property int|null $user_id
 * @property string|null $user_name As it was at the time.
 * @property string $description
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'user_name', 'description'])]
class ShipmentEvent extends Model
{
    public const null UPDATED_AT = null;

    /**
     * @return BelongsTo<Shipment, $this>
     */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
