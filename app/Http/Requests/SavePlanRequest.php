<?php

namespace App\Http\Requests;

use App\Models\Plan;
use Illuminate\Validation\Rule;

class SavePlanRequest extends FoundationRequest
{
    public function rules(): array
    {
        $plan = $this->route('plan');

        return ['name' => ['required', 'string', 'max:255'], 'slug' => ['required', 'alpha_dash', 'max:255', Rule::unique('plans', 'slug')->ignore($plan?->id)], 'description' => ['nullable', 'string', 'max:5000'],
            'billing_interval' => ['required', Rule::in(array_keys(Plan::INTERVALS))], 'price' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'], 'currency' => ['required', Rule::in(['MXN'])], 'is_active' => ['required', 'boolean']];
    }
}
