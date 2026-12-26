<?php

namespace App\Http\Requests;

use App\Models\MonitoringPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMonthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('close', MonitoringPeriod::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['closed' => ['required', 'boolean']];
    }
}
