<?php

namespace App\Http\Requests;

use App\Models\SupportRequest;
use App\Services\SupportRequests;
use Illuminate\Validation\Rule;

class StoreSupportRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SupportRequest::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(SupportRequest::TYPES))],
            'area' => ['required', Rule::in(array_keys(SupportRequest::AREAS))],
            'subject' => ['required', 'string', 'max:160', 'regex:/\S/u'],
            'description' => ['required', 'string', 'min:10', 'max:5000', 'regex:/\S/u'],
            'submission_token' => ['required', 'uuid'],
            'origin' => ['nullable', Rule::in(array_keys(SupportRequests::ORIGINS))],
            'organization_id' => ['prohibited'], 'user_id' => ['prohibited'],
            'contact_email' => ['prohibited'], 'commercial_context' => ['prohibited'],
            'status' => ['prohibited'], 'folio' => ['prohibited'], 'origin_path' => ['prohibited'],
        ];
    }
}
