<?php

namespace App\Http\Requests;

use App\Enums\SapMatchResult;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterSapRowsRequest extends FormRequest
{
    /** Clear matches that are not saved yet. */
    public const string TO_CONFIRM = 'confirm';

    /** Rows with more than one possible answer. */
    public const string TO_DECIDE = 'decide';

    public const string DONE = 'done';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'show' => ['nullable', Rule::in([
                self::TO_CONFIRM, self::TO_DECIDE, self::DONE, ...array_column(SapMatchResult::cases(), 'value'),
            ])],
        ];
    }

    /**
     * One of the constants, a SapMatchResult, or blank for all rows.
     */
    public function filter(): string
    {
        return (string) $this->validated('show');
    }
}
