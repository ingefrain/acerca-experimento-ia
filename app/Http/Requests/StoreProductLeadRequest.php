<?php
namespace App\Http\Requests;
use App\Rules\MexicanPhone;
class StoreProductLeadRequest extends FoundationRequest
{
    public function rules(): array {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'required_without:email', 'string', new MexicanPhone],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:160'],
            'message' => ['nullable', 'string', 'max:2000'],
            'company_website' => ['prohibited'],
            'submission_token' => ['required', 'regex:/\A[a-zA-Z0-9]{64}\z/'],
            'organization_id' => ['prohibited'], 'microsite_id' => ['prohibited'],
            'source' => ['prohibited'], 'status' => ['prohibited'], 'resource_name' => ['prohibited'],
        ];
    }
    protected function getRedirectUrl(): string { return route('microsites.public', $this->route('slug')).'#consulta'; }
}
