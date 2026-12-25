<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ChangeLoadRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manage', $this->route('shipment'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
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
            'quantities.*.required' => __('Enter a quantity. Use 0 to take the item off this container.'),
            'quantities.*.integer' => __('Use a whole number.'),
            'quantities.*.min' => __('Use 0 or more.'),
        ];
    }

    /**
     * The new quantities by allocation ID.
     *
     * @return array<int, int>
     */
    public function quantities(): array
    {
        return array_map(intval(...), $this->validated('quantities'));
    }
}
