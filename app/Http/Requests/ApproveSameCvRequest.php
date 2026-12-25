<?php

namespace App\Http\Requests;

use App\Models\Shipment;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ApproveSameCvRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('reviewCv', $this->shipment());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'containers' => ['required', 'array', 'list'],
            'containers.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * The containers the user saw when approving.
     *
     * @return list<int>
     */
    public function reviewedIds(): array
    {
        return array_map(intval(...), array_values($this->validated('containers')));
    }

    private function shipment(): Shipment
    {
        /** @var Shipment $shipment */
        $shipment = $this->route('shipment');

        return $shipment;
    }
}
