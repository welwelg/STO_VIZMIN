<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterShipmentsRequest extends FormRequest
{
    public const string ALL_MONTHS = 'all';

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
            'tab' => ['nullable', 'in:action,way,port,delivered'],
            'destination' => ['nullable', 'integer'],
            'line' => ['nullable', 'integer'],
            'pier' => ['nullable', 'integer'],
        ];
    }

    /**
     * Every filter as text, blank when it is not used. The month is the
     * current one by default.
     *
     * @return array{search: string, month: string, tab: string, destination: string, line: string, pier: string}
     */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search')),
            'month' => $this->validated('month') ?? now()->format('Y-m'),
            'tab' => (string) $this->validated('tab'),
            'destination' => (string) $this->validated('destination'),
            'line' => (string) $this->validated('line'),
            'pier' => (string) $this->validated('pier'),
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
