<?php

namespace App\Http\Requests;

use App\Actions\Sap\DecideSapRow;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The container that gets the CV Ref., with its quantities.
 * DecideSapRow checks that the choice is one the row really has.
 *
 * @phpstan-import-type SapChoice from DecideSapRow
 */
class DecideSapRowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('confirm', $this->route('sapImport'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'size:64'],
            'choice' => ['required', 'string', 'regex:/^(new|[1-9]\d{0,17})$/'],
            'month' => $this->input('choice') === DecideSapRow::NEW_TRIP ? ['required', 'date_format:Y-m'] : ['nullable'],
            'quantities' => ['required', 'array', 'max:500'],
            'quantities.*' => ['required', 'integer', 'min:0', 'max:99999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'choice.required' => __('Choose one of these.'),
            'month.required' => __('Choose the month.'),
            'quantities.required' => __('Enter the quantity of at least one item.'),
            'quantities.*.required' => __('Enter a quantity. Use 0 for an item that is not inside.'),
            'quantities.*.integer' => __('Use a whole number.'),
            'quantities.*.min' => __('Use 0 or more.'),
        ];
    }

    /**
     * @return SapChoice
     */
    public function choice(): array
    {
        return [
            'token' => $this->validated('token'),
            'choice' => $this->validated('choice'),
            'month' => (string) $this->validated('month'),
            'quantities' => array_map(intval(...), $this->validated('quantities')),
        ];
    }
}
