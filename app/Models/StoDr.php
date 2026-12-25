<?php

namespace App\Models;

use App\Concerns\RecordsHistory;
use App\Enums\DrStatus;
use Database\Factories\StoDrFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A delivery receipt under an STO. Its number may follow later from SAP.
 *
 * @property int $id
 * @property int $sto_id
 * @property string|null $dr_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['dr_number'])]
class StoDr extends Model
{
    /** @use HasFactory<StoDrFactory> */
    use HasFactory, RecordsHistory;

    /**
     * @return BelongsTo<Sto, $this>
     */
    public function sto(): BelongsTo
    {
        return $this->belongsTo(Sto::class);
    }

    /**
     * @return HasMany<StoItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StoItem::class)->orderBy('line_number');
    }

    /**
     * Follows from the number, so the two can never disagree.
     */
    public function status(): DrStatus
    {
        return $this->dr_number === null ? DrStatus::ToFollow : DrStatus::Available;
    }

    public function historyLabel(): string
    {
        return "STO {$this->sto?->sto_number}, ".($this->dr_number === null ? 'DR to follow' : "DR {$this->dr_number}");
    }
}
