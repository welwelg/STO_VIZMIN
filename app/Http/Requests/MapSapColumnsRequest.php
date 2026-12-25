<?php

namespace App\Http\Requests;

use App\Enums\SapField;
use App\Models\SapImport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The column letter of each field. Fields are named like SapField.
 */
class MapSapColumnsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->sapImport());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $letters = array_column($this->sapImport()->columns ?? [], 'letter');
        $rules = [];

        foreach (SapField::cases() as $field) {
            $others = array_diff(array_column(SapField::cases(), 'value'), [$field->value]);

            $rules[$field->value] = [
                'bail', $field->isRequired() ? 'required' : 'nullable', 'string', Rule::in($letters),
                ...array_map(fn (string $other): string => "different:{$other}", array_filter($others, $this->filled(...))),
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => __('Choose a column for the :attribute, or upload a file that has one.'),
            'in' => __('This column is not in the file.'),
            'different' => __('The same column is chosen twice.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_column(array_map(
            fn (SapField $field): array => ['name' => $field->value, 'label' => $field->label()],
            SapField::cases(),
        ), 'label', 'name');
    }

    /**
     * @return array<string, string>
     */
    public function mapping(): array
    {
        return array_filter($this->validated());
    }

    private function sapImport(): SapImport
    {
        /** @var SapImport */
        return $this->route('sapImport');
    }
}
