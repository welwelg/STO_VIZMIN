<?php

namespace App\Models;

use App\Enums\SapDecision;
use App\Enums\SapMatchResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One row of a SAP file, with what it means for the system and what the user
 * did with it. The match is kept up to date by RecheckSapRows until then.
 *
 * @property int $id
 * @property int $sap_import_id
 * @property int $line The Excel row.
 * @property string|null $sto_number
 * @property string|null $dr_number
 * @property string|null $cv_ref
 * @property string|null $cv_ref_clean
 * @property string|null $sd_ref
 * @property string|null $item_code
 * @property string|null $quantity
 * @property SapMatchResult $result
 * @property string|null $reason
 * @property array{cv_ref: string|null, sd_ref: string|null, dr_number: string|null} $old_values
 * @property array{cv_ref: string|null, sd_ref: string|null, dr_number: string|null} $new_values
 * @property bool $asks_trip Whether the user must say which trip it is, or that it is a new one.
 * @property int|null $sto_id
 * @property int|null $sto_dr_id
 * @property int|null $shipment_id The trip that gets the values.
 * @property int|null $other_shipment_id Another open trip that has this CV.
 * @property SapDecision|null $decision
 * @property int|null $decided_by
 * @property string|null $decided_by_name As it was at the time.
 * @property Carbon|null $decided_at
 */
class SapImportRow extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<SapImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(SapImport::class, 'sap_import_id');
    }

    /**
     * @return BelongsTo<Shipment, $this>
     */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /**
     * @return BelongsTo<Shipment, $this>
     */
    public function otherShipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'other_shipment_id');
    }

    /**
     * Everything that decides what happens with the row, to see if it changed.
     * The reason is only text.
     *
     * @return array<string, mixed>
     */
    public function meaning(): array
    {
        $values = [
            ...$this->only(['asks_trip', 'sto_id', 'sto_dr_id', 'shipment_id', 'other_shipment_id', 'old_values', 'new_values']),
            'result' => $this->result->value,
        ];

        // MySQL gives the keys of a JSON column in its own order.
        ksort($values['old_values']);
        ksort($values['new_values']);

        return $values;
    }

    /**
     * Has one possible answer, so it can be confirmed together with others.
     */
    public function isClear(): bool
    {
        return $this->decision === null
            && ! $this->asks_trip
            && in_array($this->result, SapMatchResult::clear(), true);
    }

    public function needsDecision(): bool
    {
        return $this->decision === null && $this->result->hasChange() && ! $this->isClear();
    }

    /**
     * A number SAP has for a DR to follow, while more than one could be meant.
     */
    public function asksDr(): bool
    {
        return $this->new_values['dr_number'] !== null && $this->sto_dr_id === null;
    }

    /**
     * Says the same as isClear().
     *
     * @param  Builder<SapImportRow>  $query
     */
    public function scopeClear(Builder $query): void
    {
        $query->whereNull('decision')->where('asks_trip', false)->whereIn('result', SapMatchResult::clear());
    }

    /**
     * Says the same as needsDecision().
     *
     * @param  Builder<SapImportRow>  $query
     */
    public function scopeNeedingDecision(Builder $query): void
    {
        $query->whereNull('decision')
            ->whereNotIn('result', [SapMatchResult::NoChange, SapMatchResult::Unmatched])
            ->where(fn (Builder $query) => $query
                ->where('asks_trip', true)
                ->orWhereNotIn('result', SapMatchResult::clear()));
    }

    /**
     * The open rows with the same numbers. SAP has a row for each item, and one
     * decision is for all of them.
     *
     * @return Builder<SapImportRow>
     */
    public function sameCase(): Builder
    {
        return self::query()
            ->whereNull('decision')
            ->where($this->only(['sap_import_id', 'sto_number', 'dr_number', 'cv_ref_clean', 'sd_ref']));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result' => SapMatchResult::class,
            'old_values' => 'array',
            'new_values' => 'array',
            'asks_trip' => 'boolean',
            'decision' => SapDecision::class,
            'decided_at' => 'datetime',
        ];
    }
}
