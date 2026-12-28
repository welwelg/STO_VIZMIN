<?php

namespace App\Http\Requests;

use App\Models\MonitoringPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'search' => ['nullable', 'string', 'max:255'],
            'month' => ['nullable', Rule::when($this->input('month') !== FilterShipmentsRequest::ALL_MONTHS, ['date_format:Y-m'])],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'tab' => ['nullable', 'in:waiting,late,unscheduled,dispatched'],
            'dispatched' => ['nullable', 'date_format:Y-m-d'],
            'plant' => ['nullable', 'integer'],
            'destination' => ['nullable', 'integer'],
            'status' => ['nullable', 'integer'],
        ];
    }

    /**
     * Every filter as text, blank when it is not used. The date is today by
     * default. The blank tab is the plan of the date, and without a date or tab
     * the page opens with every trip that did not leave yet. The dispatched tab
     * has a date of its own, and lists the days without it. The month is the same
     * as on STO monitoring.
     *
     * @return array{search: string, month: string, date: string, tab: string, dispatched: string, plant: string, destination: string, status: string}
     */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search')),
            'month' => $this->validated('month') ?? MonitoringPeriod::working(),
            'date' => $this->validated('date') ?? today()->toDateString(),
            'tab' => $this->validated('tab') ?? ($this->validated('date') === null ? 'waiting' : ''),
            'dispatched' => (string) $this->validated('dispatched'),
            'plant' => (string) $this->validated('plant'),
            'destination' => (string) $this->validated('destination'),
            'status' => (string) $this->validated('status'),
        ];
    }
}
