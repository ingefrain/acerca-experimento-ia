<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreChargeWaiverRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_super_admin;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'reason' => ['required', 'string', 'min:8', 'max:2000'],
            'grants_coverage' => ['required', Rule::in(['0', '1', 0, 1, false, true])],
            'coverage_confirmation' => ['exclude_unless:grants_coverage,1', 'required', 'accepted'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
