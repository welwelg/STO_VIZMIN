<?php

namespace App\Http\Requests;

use App\Http\Controllers\DispatchPlanController;
use App\Models\Shipment;
use App\Models\Sto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * The changed details of the dispatch plan, by trip ID and by STO ID.
 */
class SaveDispatchPlanRequest extends FormRequest
{
    /**
     * What a trip allows also depends on what it already has, so
     * SaveDispatchPlan checks that.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user->can('viewAny', Shipment::class)
            && array_diff($this->fieldsOf('trips'), array_diff((new Shipment)->editableFields($user), DispatchPlanController::LATER_FIELDS)) === []
            && array_diff($this->fieldsOf('stos'), array_diff(ChangeStoDetailRequest::editableFields($user), ['dr_number'])) === [];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'trips' => ['required_without:stos', 'array', 'max:100'],
            'stos' => ['array', 'max:1000'],
            'trips.*' => ['array:version,details'],
            'stos.*' => ['array:version,details'],
            'trips.*.version' => ['required', 'integer'],
            'stos.*.version' => ['required', 'integer'],
            'trips.*.details' => ['required', 'array'],
            'stos.*.details' => ['required', 'array'],
        ];

        foreach ($this->trips() as $id => $trip) {
            foreach (Arr::only(UpdateShipmentRequest::fieldRules($trip), $this->fieldsOf('trips', $id)) as $field => $fieldRules) {
                $rules["trips.{$id}.details.{$field}"] = $fieldRules;
            }
        }

        $stoRules = ['critical_rdd' => SaveStoRequest::CRITICAL_RDD_RULES, ...SaveStoRequest::detailRules(new Sto)];

        foreach ($this->stos()->keys() as $id) {
            foreach (Arr::only($stoRules, $this->fieldsOf('stos', $id)) as $field => $fieldRules) {
                $rules["stos.{$id}.details.{$field}"] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->trips()->count() !== count($this->array('trips')) || $this->stos()->count() !== count($this->array('stos'))) {
                    $validator->errors()->add('trips', __('Some of these containers are no longer in the list. Refresh the page and check them.'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return Arr::prependKeysWith((new UpdateShipmentRequest)->messages(), 'trips.*.details.');
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = fn (array $fields, array $known): array => array_map(
            fn (string $field): string => $known[$field] ?? str_replace('_', ' ', $field),
            array_combine($fields, $fields),
        );

        return [
            ...Arr::prependKeysWith($names($this->fieldsOf('trips'), (new UpdateShipmentRequest)->attributes()), 'trips.*.details.'),
            ...Arr::prependKeysWith($names($this->fieldsOf('stos'), (new SaveStoRequest)->attributes()), 'stos.*.details.'),
        ];
    }

    /**
     * The trips to change that this user may see, by ID.
     *
     * @return Collection<int, Shipment>
     */
    public function trips(): Collection
    {
        return once(fn (): Collection => Shipment::query()->visibleTo($this->user())
            ->whereKey(array_keys($this->array('trips')))->get()->toBase()->keyBy('id'));
    }

    /**
     * @return Collection<int, Sto>
     */
    public function stos(): Collection
    {
        return once(fn (): Collection => Sto::query()->visibleTo($this->user())
            ->whereKey(array_keys($this->array('stos')))->get()->toBase()->keyBy('id'));
    }

    /**
     * @param  'trips'|'stos'  $list
     * @return array<int, array{version: int, details: array<string, mixed>}>
     */
    public function changes(string $list): array
    {
        return array_map(
            fn (array $change): array => ['version' => (int) $change['version'], 'details' => $change['details']],
            $this->validated($list) ?? [],
        );
    }

    /**
     * The names of the details that were sent, of one record or of all.
     *
     * @param  'trips'|'stos'  $list
     * @return list<string>
     */
    private function fieldsOf(string $list, ?int $id = null): array
    {
        $changes = $id === null ? $this->array($list) : Arr::only($this->array($list), [$id]);
        $fields = [];

        foreach ($changes as $change) {
            if (is_array($change) && is_array($change['details'] ?? null)) {
                array_push($fields, ...array_map(strval(...), array_keys($change['details'])));
            }
        }

        return array_values(array_unique($fields));
    }
}
