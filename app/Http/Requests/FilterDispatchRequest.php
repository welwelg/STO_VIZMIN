<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class FilterDispatchRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'tab' => ['nullable', 'in:waiting,late,unscheduled'],
            'plant' => ['nullable', 'integer'],
            'destination' => ['nullable', 'integer'],
            'status' => ['nullable', 'integer'],
        ];
    }

    /**
     * Every filter as text, blank when it is not used. The date is today by
     * default. The blank tab is the plan of the date, and without a date or tab
     * the page opens with every trip that did not leave yet.
     *
     * @return array{date: string, tab: string, plant: string, destination: string, status: string}
     */
    public function filters(): array
    {
        return [
            'date' => $this->validated('date') ?? today()->toDateString(),
            'tab' => $this->validated('tab') ?? ($this->validated('date') === null ? 'waiting' : ''),
            'plant' => (string) $this->validated('plant'),
            'destination' => (string) $this->validated('destination'),
            'status' => (string) $this->validated('status'),
        ];
    }
}
