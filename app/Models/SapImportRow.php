<?php

namespace App\Models;

use App\Enums\SapMatchResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of a SAP file, with what it means for the system. Rows are only
 * written in bulk, by the ReadSapFile job.
 *
 * @property int $id
 * @property int $sap_import_id
 * @property int $line The Excel row.
 * @property string|null $sto_number
 * @property string|null $dr_number
 * @property string|null $cv_ref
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result' => SapMatchResult::class,
            'old_values' => 'array',
            'new_values' => 'array',
            'asks_trip' => 'boolean',
        ];
    }
}
