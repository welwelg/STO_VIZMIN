<?php

namespace App\Http\Requests;

use App\Models\Shipment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * Gives several trips the same details. Only the fields that are sent change.
 */
class UpdateDispatchPlanRequest extends FormRequest
{
    /**
     * What containers can have in common. A plate, CV Ref. or booking number is
     * for one container.
     */
    private const array FIELDS = [
        'trucker_id', 'warehouse_status_id', 'dispatch_schedule', 'date_dispatched', 'call_time_from', 'call_time_to',
        'booking_date', 'shipment_mode_id', 'shipping_line_id', 'vessel', 'etd', 'eta_port', 'latest_etd', 'latest_eta_port',
    ];

    /**
     * What each trip allows depends on what it already has, so UpdateTrips
     * checks that.
     */
    public function authorize(): bool
    {
        $allowed = array_intersect(self::FIELDS, (new Shipment)->editableFields($this->user()));

        return $this->user()->can('viewAny', Shipment::class)
            && $allowed !== []
            && array_diff(array_keys($this->only(self::FIELDS)), $allowed) === [];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'trips' => ['required', 'array', 'list', 'max:100'],
            'trips.*.id' => ['required', 'integer', 'distinct'],
            'trips.*.version' => ['required', 'integer'],
            ...array_map(
                fn (array $rules): array => ['sometimes', 'required', ...$rules],
                Arr::only(UpdateShipmentRequest::fieldRules(new Shipment), self::FIELDS),
            ),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->only(self::FIELDS) === []) {
                    $validator->errors()->add('trips', __('Fill in at least one detail to change.'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return (new UpdateShipmentRequest)->messages();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return (new UpdateShipmentRequest)->attributes();
    }

    /**
     * The version the user saw, by trip ID.
     *
     * @return array<int, int>
     */
    public function versions(): array
    {
        return array_map(intval(...), array_column($this->validated('trips'), 'version', 'id'));
    }

    /**
     * @return array<string, mixed>
     */
    public function shipmentAttributes(): array
    {
        return Arr::except($this->validated(), ['trips']);
    }
}
