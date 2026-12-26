<?php

namespace App\Http\Requests;

use App\Enums\TableColumn;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The filters of the full table, for the page and for its Excel export.
 */
class FilterTableRequest extends FilterShipmentsRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'show' => ['nullable', 'in:month,carried,waiting'],
            'sort' => ['nullable', Rule::enum(TableColumn::class)->only(TableColumn::visibleTo($this->user()))],
            'direction' => ['nullable', 'in:asc,desc'],
        ];
    }

    /**
     * @return array{search: string, month: string, tab: string, plant: string, destination: string, line: string, pier: string, show: string, sort: string, direction: string}
     */
    public function filters(): array
    {
        return [
            ...parent::filters(),
            'show' => (string) $this->validated('show'),
            'sort' => (string) $this->validated('sort'),
            'direction' => $this->validated('direction') ?? 'asc',
        ];
    }
}
