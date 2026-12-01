<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreChargeRequest extends FoundationRequest
{
    public function rules(): array
    {
        $executive = $this->user()->isCommercialExecutive();
        return ['currency' => ['sometimes', Rule::in(['MXN'])],
            'status' => ['prohibited'], 'paid_at' => ['prohibited'], 'organization_id' => ['prohibited'],
            'kind' => ['required', Rule::in($executive ? ['manual'] : ['manual', 'subscription'])],
            'subscription_id' => $executive ? ['prohibited'] : ['nullable', 'integer', Rule::requiredIf($this->input('kind') === 'subscription')],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'due_date' => ['required', 'date_format:Y-m-d'], 'concept' => ['required', 'string', 'max:255']];
    }
}
