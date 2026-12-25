<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShowDashboardRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['month' => ['nullable', 'date_format:Y-m']];
    }

    /**
     * The month to report on, such as "2026-12". The current one by default.
     */
    public function month(): string
    {
        return $this->validated('month') ?? now()->format('Y-m');
    }
}
