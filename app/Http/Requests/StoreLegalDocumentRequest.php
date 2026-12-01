<?php

namespace App\Http\Requests;

use App\Models\LegalDocument;
use Illuminate\Validation\Rule;

class StoreLegalDocumentRequest extends FoundationRequest
{
    public function rules(): array
    {
        $organization = $this->route('organization');
        $scope = $organization ? 'organization:'.$organization->id : 'global';

        $external = $organization && $this->input('delivery_mode') === 'external';
        return [
            'delivery_mode' => ['nullable', Rule::in($organization ? ['internal', 'external'] : ['internal'])],
            'type' => ['bail', 'required', 'string', Rule::in($organization ? ['privacy_notice'] : array_keys(LegalDocument::TYPES))],
            'title' => ['required', 'string', 'max:255'], 'version' => $organization ? ['nullable', 'integer'] : ['bail', 'required', 'integer', 'min:1', 'max:2147483647', Rule::unique('legal_documents')->ignore($this->route('document')?->id)->where('scope_key', $scope)->where('type', is_string($this->input('type')) ? $this->input('type') : '')],
            'content' => [$external ? 'nullable' : 'required', 'string', 'max:50000'], 'effective_at' => ['required', 'date_format:Y-m-d'],
            'external_url' => [$external ? 'required' : 'nullable', 'url:http,https', 'max:2048', function ($attribute, $value, $fail) use ($external) { if ($external && ! \App\Support\PublicHttpsUrl::valid($value)) $fail('Indica una URL HTTPS pública sin credenciales.'); }],
            'responsible_name' => [$organization && $this->input('type') === 'privacy_notice' ? 'required' : 'nullable', 'string', 'max:255'],
            'privacy_email' => [$organization && $this->input('type') === 'privacy_notice' ? 'required' : 'nullable', 'email', 'max:255'],
            'organization_id' => ['prohibited'], 'created_by' => ['prohibited'], 'status' => ['prohibited'], 'published_at' => ['prohibited'], 'scope_key' => ['prohibited'],
        ];
    }
}
