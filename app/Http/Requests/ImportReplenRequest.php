<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ImportReplenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('import', $this->route('replen'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['month' => ['required', 'date_format:Y-m']];
    }
}
