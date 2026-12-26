<?php

namespace App\Http\Requests;

use App\Models\Shipment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterArrivalsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'tab' => ['nullable', Rule::in(Shipment::ARRIVAL_FIELDS)],
            'destination' => ['nullable', 'integer'],
        ];
    }

    /**
     * Every filter as text, blank when it is not used.
     *
     * @return array{search: string, tab: string, destination: string}
     */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search')),
            'tab' => (string) $this->validated('tab'),
            'destination' => (string) $this->validated('destination'),
        ];
    }
}
