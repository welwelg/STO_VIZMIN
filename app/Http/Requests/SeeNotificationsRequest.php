<?php

namespace App\Http\Requests;

use App\Models\Shipment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SeeNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Shipment::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['latest_id' => ['required', 'integer', 'exists:shipment_events,id']];
    }
}
