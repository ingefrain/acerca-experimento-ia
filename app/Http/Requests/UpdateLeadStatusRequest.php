<?php

namespace App\Http\Requests;

use App\Models\Lead;
use Illuminate\Validation\Rule;

class UpdateLeadStatusRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['status' => ['required', Rule::in(array_keys(Lead::STATUSES))]];
    }
}
