<?php

namespace App\Http\Requests;

use App\Enums\PermissionName;
use App\Models\Destination;
use App\Models\Product;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveStoRequest extends FormRequest
{
    public const array CRITICAL_RDD_RULES = ['nullable', 'string', 'max:2000'];

    public function authorize(): Response
    {
        $sto = $this->sto();

        return $sto->exists ? Gate::inspect('update', $sto) : Gate::inspect('create', Sto::class);
    }

    /**
     * Get the validation rules that apply to the request. Fields the user may
     * not change have no rule, so they are left out of the saved values.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $sto = $this->sto();
        $details = self::detailRules($sto);
        $details['destination_id'][] = $this->ownBranchOnly();

        return [
            'version' => $sto->exists ? ['required', 'integer'] : ['exclude'],
            ...($this->user()->can(PermissionName::ManageStos) ? $details : []),
            ...($this->user()->can(PermissionName::EditCriticalRdd)
                ? ['critical_rdd' => ['present', ...self::CRITICAL_RDD_RULES]]
                : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sto_number' => 'STO #',
            'sto_date' => 'STO date',
            'str_ref' => 'STR Ref.',
            'critical_rdd' => 'CRITICAL-RDD',
            'source_plant_id' => 'source plant',
            'destination_id' => 'destination',
            'drs.*.dr_number' => 'DR #',
            'drs.*.items.*.product_id' => 'product',
            'drs.*.items.*.quantity' => 'quantity',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sto_number.unique' => __('This STO # is already in the system.'),
            'drs.required' => __('Add at least one DR. Leave its number blank if it is to follow.'),
            'drs.*.dr_number.distinct' => __('This DR # is on this STO twice.'),
            'drs.*.items.required' => __('Add at least one item to this DR.'),
            'drs.*.items.*.quantity.integer' => __('Use a whole number.'),
            'drs.*.items.*.quantity.min' => __('The quantity must be more than zero.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && $this->drs() !== null) {
                    $this->rejectDrNumbersOfOtherStos($validator);
                    $this->rejectUnknownProducts($validator);
                    $this->keepDeliveredProducts($validator);
                }
            },
        ];
    }

    /**
     * The STO's own columns that this user may change.
     *
     * @return array<string, mixed>
     */
    public function stoAttributes(): array
    {
        return Arr::except($this->validated(), ['drs', 'version']);
    }

    /**
     * The DRs with their items, or null when this user may not change them.
     *
     * @return list<array{id?: int|null, dr_number?: string|null, items: list<array{id?: int|null, product_id: int, quantity: int}>}>|null
     */
    public function drs(): ?array
    {
        return $this->user()->can(PermissionName::ManageStos) ? array_values($this->input('drs')) : null;
    }

    /**
     * The STO being updated, or a new one.
     */
    public function sto(): Sto
    {
        $sto = $this->route('sto');

        return $sto instanceof Sto ? $sto : new Sto;
    }

    /**
     * The rules of an STO with its DRs and items. The import of old data uses
     * them too.
     *
     * @return array<string, list<mixed>>
     */
    public static function detailRules(Sto $sto): array
    {
        return [
            'sto_number' => ['required', 'string', 'max:50', Rule::unique(Sto::class)->ignore($sto)],
            'source_plant_id' => ['required', 'integer', SourcePlant::selectableRule($sto->source_plant_id)],
            'destination_id' => ['bail', 'required', 'integer', Destination::selectableRule($sto->destination_id)],
            'source_area' => ['nullable', 'string', 'max:100'],
            'sto_date' => ['nullable', 'date_format:Y-m-d'],
            'transmittal_date' => ['nullable', 'date_format:Y-m-d'],
            'plan_to_dispatch_transmittal' => ['nullable', 'string', 'max:100'],
            'weeks_cover' => ['nullable', 'string', 'max:100'],
            'str_ref' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'drs' => ['required', 'array', 'list', 'max:100'],
            'drs.*' => ['array'],
            'drs.*.id' => ['nullable', 'integer'],
            'drs.*.dr_number' => ['nullable', 'string', 'max:50', 'distinct:ignore_case'],
            'drs.*.items' => ['required', 'array', 'list', 'max:200'],
            'drs.*.items.*' => ['array'],
            'drs.*.items.*.id' => ['nullable', 'integer', 'distinct'],
            'drs.*.items.*.product_id' => ['required', 'integer'],
            'drs.*.items.*.quantity' => ['required', 'integer', 'min:1', 'max:99999999'],
            'drs.*.items.*.weeks_cover' => ['nullable', 'numeric', 'between:0,99999'],
            'drs.*.items.*.str_ref' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Otherwise someone limited to a branch could save an STO they cannot see.
     */
    private function ownBranchOnly(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (Destination::query()->whereKey($value)->visibleTo($this->user())->doesntExist()) {
                $fail(__('Choose a destination of your own branch.'));
            }
        };
    }

    private function rejectDrNumbersOfOtherStos(Validator $validator): void
    {
        $taken = StoDr::query()
            ->whereIn('dr_number', array_filter(Arr::pluck($this->drs(), 'dr_number')))
            ->when($this->sto()->exists, fn ($query) => $query->where('sto_id', '!=', $this->sto()->id))
            ->pluck('dr_number')
            ->map(Str::lower(...));

        foreach ($this->drs() as $index => $dr) {
            if ($taken->contains(Str::lower($dr['dr_number'] ?? ''))) {
                $validator->errors()->add("drs.{$index}.dr_number", __('This DR # is already on another STO.'));
            }
        }
    }

    /**
     * Checked together, so a long STO does not need a query for every line. An
     * inactive product stays allowed on an STO that already has it.
     */
    private function rejectUnknownProducts(Validator $validator): void
    {
        $productIds = Arr::flatten(array_map(fn (array $dr): array => Arr::pluck($dr['items'], 'product_id'), $this->drs()));

        $allowed = Product::query()
            ->whereKey($productIds)
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->orWhereIn('id', $this->sto()->items()->select('product_id')))
            ->pluck('id');

        foreach ($this->drs() as $drIndex => $dr) {
            foreach ($dr['items'] as $itemIndex => $item) {
                if (! $allowed->contains((int) $item['product_id'])) {
                    $validator->errors()->add("drs.{$drIndex}.items.{$itemIndex}.product_id", __('Choose a product from the list.'));
                }
            }
        }
    }

    /**
     * Another product here would also change what a delivered trip carried.
     */
    private function keepDeliveredProducts(Validator $validator): void
    {
        $locked = $this->sto()->exists ? $this->sto()->lockedProductsFor($this->user()) : collect();

        foreach ($this->drs() as $drIndex => $dr) {
            foreach ($dr['items'] as $itemIndex => $item) {
                $productId = $locked->get($item['id'] ?? null);

                if ($productId !== null && $productId !== (int) $item['product_id']) {
                    $validator->errors()->add("drs.{$drIndex}.items.{$itemIndex}.product_id", __('This item is already delivered, so its product cannot change. Ask an admin.'));
                }
            }
        }
    }
}
