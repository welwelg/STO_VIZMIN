<?php

namespace App\Http\Requests;

/**
 * The filters of the dispatch plan, and which of its loading plans to export.
 */
class ExportLoadingPlanRequest extends FilterDispatchRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // A key of SplitLoadingPlans.
            'plan' => ['required', 'string', 'max:50'],
        ];
    }
}
