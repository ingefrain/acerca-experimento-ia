<?php

namespace App\Http\Requests;

use App\Models\PrivacyRequest;
use Illuminate\Validation\Rule;

class StorePrivacyRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['type' => ['required', Rule::in(array_keys(PrivacyRequest::TYPES))], 'description' => ['required', 'string', 'max:3000'],
            'target' => ['required', Rule::in(['acerca', 'organization'])],
            'user_id' => ['prohibited'], 'organization_id' => ['prohibited'], 'status' => ['prohibited'], 'resolution_notes' => ['prohibited']];
    }
}
