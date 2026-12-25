<?php

namespace App\Http\Requests;

use App\Enums\PermissionName;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * The rules of the STO form, for only the details that were sent.
 */
class ChangeStoDetailRequest extends SaveStoRequest
{
    private const array FIELDS = [
        'source_area', 'sto_date', 'transmittal_date', 'plan_to_dispatch_transmittal', 'weeks_cover', 'str_ref',
    ];

    /**
     * The details this user may change in place.
     *
     * @return list<string>
     */
    public static function editableFields(User $user): array
    {
        return [
            ...($user->can(PermissionName::EditCriticalRdd) ? ['critical_rdd'] : []),
            ...($user->can(PermissionName::ManageStos) ? [...self::FIELDS, 'dr_number'] : []),
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fields = array_intersect(['critical_rdd', ...self::FIELDS], array_keys($this->all()));

        return [
            ...Arr::only(parent::rules(), ['version', ...$fields]),
            ...($this->user()->can(PermissionName::ManageStos) && $this->has('dr') ? [
                'dr' => ['bail', 'array:id,dr_number', $this->drOfThisSto()],
                'dr.id' => ['required', 'integer'],
                'dr.dr_number' => ['present', 'nullable', 'string', 'max:50'],
            ] : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'dr.dr_number' => 'DR #'];
    }

    /**
     * @return array<string, mixed>
     */
    public function stoAttributes(): array
    {
        return Arr::except(parent::stoAttributes(), ['dr']);
    }

    /**
     * All DRs as they are, with the new number for the one that was changed.
     */
    public function drs(): ?array
    {
        if (! $this->has('dr') || ! $this->user()->can(PermissionName::ManageStos)) {
            return null;
        }

        return once(fn (): array => array_values($this->sto()->drs()->with('items')->get()
            ->map(fn (StoDr $dr): array => [
                'id' => $dr->id,
                'dr_number' => $dr->id === $this->integer('dr.id') ? $this->input('dr.dr_number') : $dr->dr_number,
                'items' => array_values($dr->items
                    ->map(fn (StoItem $item): array => $item->only(['id', 'product_id', 'quantity']))
                    ->all()),
            ])
            ->all()));
    }

    private function drOfThisSto(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $numbers = $this->sto()->drs()->pluck('dr_number', 'id');
            $id = $this->integer('dr.id');

            if (! $numbers->has($id)) {
                $fail(__('This DR is no longer on the STO.'));

                return;
            }

            $number = Str::lower($this->string('dr.dr_number')->toString());

            if ($number !== '' && $numbers->except([$id])->map(fn (?string $other): string => Str::lower((string) $other))->contains($number)) {
                $fail(__('This DR # is on this STO twice.'));
            }
        };
    }
}
