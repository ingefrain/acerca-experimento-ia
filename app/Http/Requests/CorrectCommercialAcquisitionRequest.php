<?php

namespace App\Http\Requests;

class CorrectCommercialAcquisitionRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('internal');
    }

    public function rules(): array
    {
        $rules = app(\App\Services\CommercialAcquisition::class)->rules($this->user());
        $rules['acquired_by'][] = 'present';
        return $rules + ['reason' => ['required', 'string', 'max:2000']];
    }
}
