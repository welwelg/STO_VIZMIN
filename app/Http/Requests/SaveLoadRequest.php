<?php

namespace App\Http\Requests;

use App\Models\Shipment;
use App\Models\ShippingLine;
use App\Models\StoItem;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Items to load, on a new trip or on an existing one.
 */
class SaveLoadRequest extends FormRequest
{
    public function authorize(): Response
    {
        $shipment = $this->shipment();

        return $shipment === null
            ? Gate::inspect('create', Shipment::class)
            : Gate::inspect('manage', $shipment);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...($this->shipment() === null ? [
                'month' => ['required', 'date_format:Y-m'],
                'booking_date' => ['nullable', 'date_format:Y-m-d'],
                'shipping_line_id' => ['nullable', 'integer', ShippingLine::selectableRule()],
                'cv_ref' => ['nullable', 'string', 'max:50'],
            ] : [
                'version' => ['required', 'integer'],
            ]),
            'loads' => ['required', 'array', 'list', 'max:500'],
            'loads.*.item_id' => ['required', 'integer', 'distinct'],
            'loads.*.quantity' => ['required', 'integer', 'min:1', 'max:99999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'shipping_line_id' => 'shipping line',
            'cv_ref' => 'CV Ref.',
            'loads.*.quantity' => 'quantity',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'loads.required' => __('Choose at least one item to load.'),
            'loads.*.quantity.integer' => __('Use a whole number.'),
            'loads.*.quantity.min' => __('The quantity must be more than zero.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $ids = array_column($this->loads(), 'item_id');
                $visible = StoItem::query()
                    ->whereKey($ids)
                    ->whereHas('dr.sto', fn ($query) => $query->visibleTo($this->user()))
                    ->count();

                if ($visible !== count($ids)) {
                    $validator->errors()->add('loads', __('Some of these items are no longer available. Search for them again.'));
                }
            },
        ];
    }

    /**
     * The details of a new trip.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return Arr::except($this->validated(), 'loads');
    }

    /**
     * @return list<array{item_id: int, quantity: int}>
     */
    public function loads(): array
    {
        return array_values(array_map(fn (array $load): array => [
            'item_id' => (int) $load['item_id'],
            'quantity' => (int) $load['quantity'],
        ], $this->input('loads')));
    }

    /**
     * The trip to load on, or null for a new one.
     */
    public function shipment(): ?Shipment
    {
        $shipment = $this->route('shipment');

        return $shipment instanceof Shipment ? $shipment : null;
    }
}
