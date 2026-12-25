<?php

namespace App\Http\Requests;

use App\Models\Sto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterStosRequest extends FormRequest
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
            'month' => ['nullable', Rule::when($this->input('month') !== Sto::NO_DATE, ['date_format:Y-m'])],
            'plant' => ['nullable', 'integer'],
            'destination' => ['nullable', 'integer'],
            'dr' => ['nullable', 'in:to_follow'],
        ];
    }

    /**
     * Every filter as text, blank when it is not used.
     *
     * @return array{search: string, month: string, plant: string, destination: string, dr: string}
     */
    public function filters(): array
    {
        return [
            'search' => (string) $this->validated('search'),
            'month' => (string) $this->validated('month'),
            'plant' => (string) $this->validated('plant'),
            'destination' => (string) $this->validated('destination'),
            'dr' => (string) $this->validated('dr'),
        ];
    }
}
