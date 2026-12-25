<?php

namespace App\Http\Requests\Admin;

use App\Enums\MasterDataList;
use App\Enums\PlantGroup;
use App\Models\Branch;
use App\Models\MasterRecord;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveMasterRecordRequest extends FormRequest
{
    private ?MasterRecord $record = null;

    /**
     * Extra spaces would let the same name in twice.
     */
    protected function prepareForValidation(): void
    {
        foreach ($this->masterDataList()->fields() as $field) {
            $value = $this->input($field['name']);

            if (is_string($value)) {
                $value = Str::squish($value);
                $this->merge([$field['name'] => $value === '' ? null : $value]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = ['is_active' => ['required', 'boolean']];

        foreach ($this->masterDataList()->fields() as $field) {
            $rules[$field['name']] = [
                ($field['optional'] ?? false) ? 'nullable' : 'required',
                ...match ($field['choices'] ?? null) {
                    'branches' => ['integer', Branch::selectableRule($this->record()->getOriginal($field['name']))],
                    'plant_groups' => [Rule::enum(PlantGroup::class)],
                    null => [
                        'string',
                        'max:'.($field['max'] ?? 255),
                        ...(($field['repeats'] ?? false) ? [] : [$this->notTaken($field['label'])]),
                    ],
                },
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_map(Str::lower(...), array_column($this->masterDataList()->fields(), 'label', 'name'));
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->record()->isBuiltIn() && ! $this->boolean('is_active')) {
                    $validator->errors()->add('is_active', __('A built-in status cannot be deactivated.'));
                }
            },
        ];
    }

    /**
     * The record being updated, or a new one of the right kind.
     */
    public function record(): MasterRecord
    {
        $id = $this->route('record');
        $model = $this->masterDataList()->model();

        return $this->record ??= is_string($id) ? $model::query()->findOrFail((int) $id) : new $model;
    }

    /**
     * Values differing only in case look the same on screen, so they count as taken.
     */
    private function notTaken(string $label): Closure
    {
        return function (string $attribute, string $value, Closure $fail) use ($label): void {
            $taken = $this->record()->newQuery()
                ->where(fn (Builder $query) => $query
                    ->where($attribute, $value)
                    ->orWhereLike($attribute, addcslashes($value, '%_\\')))
                ->whereKeyNot($this->record()->getKey())
                ->exists();

            if ($taken) {
                $fail(__('This :field is already used by another :record.', [
                    'record' => $this->masterDataList()->singular(),
                    'field' => Str::lower($label),
                ]));
            }
        };
    }

    private function masterDataList(): MasterDataList
    {
        $list = $this->route('list');

        return $list instanceof MasterDataList ? $list : MasterDataList::from((string) $list);
    }
}
