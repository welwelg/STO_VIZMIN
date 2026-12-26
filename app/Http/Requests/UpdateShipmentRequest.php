<?php

namespace App\Http\Requests;

use App\Enums\PermissionName;
use App\Models\Shipment;
use App\Models\ShipmentMode;
use App\Models\ShippingLine;
use App\Models\Trucker;
use App\Models\WarehouseStatus;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Changes only the fields that are sent, because the page saves them one by one.
 */
class UpdateShipmentRequest extends FormRequest
{
    public function authorize(): Response
    {
        $shipment = $this->shipment();

        // Someone else just changed what this user may still edit on this page,
        // such as by confirming the delivery. LockShipment stops the save and
        // says so.
        if ($this->isOutdated() && $this->user()->canAny([
            PermissionName::ManageShipments,
            PermissionName::ManageDispatch,
            PermissionName::UpdateArrivals,
        ])) {
            return Gate::inspect('view', $shipment);
        }

        $update = Gate::inspect('update', $shipment);

        if ($update->denied()) {
            return $update;
        }

        $notAllowed = array_diff(array_keys($this->only(array_keys(self::fieldRules($shipment)))), $shipment->editableFields($this->user()));

        return $notAllowed === [] ? Response::allow() : Response::deny();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
            'reason' => [$this->correctsArrival() ? 'required' : 'exclude', 'string', 'max:300'],
            ...array_map(fn (array $rules): array => ['sometimes', ...$rules], self::fieldRules($this->shipment())),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => __('Say why this date is being corrected.'),
            ...array_fill_keys(
                array_map(fn (string $field): string => "{$field}.before_or_equal", ['date_dispatched', 'atd', ...Shipment::ARRIVAL_FIELDS]),
                __('The :attribute cannot be in the future.'),
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ata_port' => 'ATA port',
            'atd' => 'ATD',
            'cv_ref' => 'CV Ref.',
            'eta_port' => 'ETA port',
            'etd' => 'ETD',
            'first_leg_sd_ref' => 'SD Ref. (1st leg)',
            'latest_eta_port' => 'latest ETA port',
            'latest_etd' => 'latest ETD',
            'sd_ref' => 'SD Ref. (2nd leg)',
            'shipment_mode_id' => 'shipment mode',
            'shipping_line_id' => 'shipping line',
            'trucker_id' => 'trucker',
            'warehouse_status_id' => 'status at warehouse',
        ];
    }

    /**
     * The changed fields.
     *
     * @return array<string, mixed>
     */
    public function shipmentAttributes(): array
    {
        return Arr::except($this->validated(), ['version', 'reason']);
    }

    /**
     * The rules of each field. The import of old data uses them too.
     *
     * @return array<string, list<mixed>>
     */
    public static function fieldRules(Shipment $shipment): array
    {
        $date = ['nullable', 'date_format:Y-m-d'];
        // It already happened. Only planned dates, such as the latest ETA, can be ahead.
        $actual = [...$date, 'before_or_equal:today'];
        $time = ['nullable', 'date_format:H:i'];
        $text = fn (int $max): array => ['nullable', 'string', "max:{$max}"];

        return [
            'month' => ['required', 'date_format:Y-m'],
            'shipping_line_id' => ['nullable', 'integer', ShippingLine::selectableRule($shipment->shipping_line_id)],
            'cv_ref' => $text(50),
            'first_leg_sd_ref' => $text(50),
            'sd_ref' => $text(50),
            'booking_no' => $text(50),
            'vessel' => $text(100),
            'shipment_mode_id' => ['nullable', 'integer', ShipmentMode::selectableRule($shipment->shipment_mode_id)],
            'booking_date' => $date,
            'etd' => $date,
            'eta_port' => $date,
            'latest_etd' => $date,
            'latest_eta_port' => $date,
            'atd' => $actual,
            'notes' => $text(2000),
            'trucker_id' => ['nullable', 'integer', Trucker::selectableRule($shipment->trucker_id)],
            'plate_number' => $text(50),
            'warehouse_status_id' => ['required', 'integer', WarehouseStatus::selectableRule($shipment->warehouse_status_id)],
            'dispatch_schedule' => $date,
            'call_time_from' => $time,
            'call_time_to' => $time,
            'date_dispatched' => $actual,
            'remarks' => $text(2000),
            'dispatch_remarks' => $text(2000),
            'ata_port' => $actual,
            'discharged_date' => $actual,
            'delivered_date' => $actual,
        ];
    }

    /**
     * Whether the page is older than the trip. The version only goes up, so
     * such a save can never go through.
     */
    private function isOutdated(): bool
    {
        return $this->integer('version') < $this->shipment()->version;
    }

    private function correctsArrival(): bool
    {
        if ($this->isOutdated()) {
            return false;
        }

        foreach (Shipment::ARRIVAL_FIELDS as $field) {
            if ($this->has($field) && $this->shipment()->getAttribute($field) !== null) {
                return true;
            }
        }

        return false;
    }

    private function shipment(): Shipment
    {
        $shipment = $this->route('shipment');
        assert($shipment instanceof Shipment);

        return $shipment;
    }
}
