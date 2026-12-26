<?php

namespace App\Http\Requests;

use App\Enums\TripFigure;
use App\Models\MonitoringPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterShipmentsRequest extends FormRequest
{
    public const string ALL_MONTHS = 'all';

    /** The number of the dashboard that is not one of the report's own trips. */
    public const string CARRIED_OVER = 'carried_over';

    /** The tabs of the list that follow a trip, in the order it travels. */
    public const array STOPS = [
        TripFigure::AtOriginPort,
        TripFigure::InTransit,
        TripFigure::AtDestinationPort,
        TripFigure::Delivered,
    ];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'month' => ['nullable', Rule::when($this->input('month') !== self::ALL_MONTHS, ['date_format:Y-m'])],
            'tab' => ['nullable', Rule::in(['action', ...array_column(self::STOPS, 'value')])],
            'plant' => ['nullable', 'integer'],
            'destination' => ['nullable', 'integer'],
            'line' => ['nullable', 'integer'],
            'pier' => ['nullable', 'integer'],
            'figure' => ['nullable', Rule::in([self::CARRIED_OVER, ...array_column(TripFigure::cases(), 'value')])],
            'plants' => ['nullable', 'array', 'list', 'max:100'],
            'plants.*' => ['integer'],
            'destinations' => ['nullable', 'array', 'list', 'max:100'],
            'destinations.*' => ['integer'],
        ];
    }

    /**
     * Every filter as text, blank when it is not used. The month is the
     * one to work in by default.
     *
     * @return array{search: string, month: string, tab: string, plant: string, destination: string, line: string, pier: string}
     */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search')),
            'month' => $this->validated('month') ?? MonitoringPeriod::working(),
            'tab' => (string) $this->validated('tab'),
            'plant' => (string) $this->validated('plant'),
            'destination' => (string) $this->validated('destination'),
            'line' => (string) $this->validated('line'),
            'pier' => (string) $this->validated('pier'),
        ];
    }

    /**
     * The number of the dashboard that was opened: a TripFigure, CARRIED_OVER,
     * or blank for the normal list.
     *
     * @return array{figure: string, plants: list<int>, destinations: list<int>}
     */
    public function report(): array
    {
        return [
            'figure' => (string) $this->validated('figure'),
            'plants' => array_map(intval(...), array_values($this->validated('plants') ?? [])),
            'destinations' => array_map(intval(...), array_values($this->validated('destinations') ?? [])),
        ];
    }

    /**
     * The chosen month, or null for all months.
     */
    public function month(): ?string
    {
        $month = $this->filters()['month'];

        return $month === self::ALL_MONTHS ? null : $month;
    }
}
