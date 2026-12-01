<?php

namespace App\Http\Requests;

use App\Models\Organization;
use App\Rules\MexicanPhone;

class BookingRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer'],
            'service_id' => ['required', 'integer'],
            'staff_member_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', new MexicanPhone],
            'customer_email' => [Organization::where('slug', $this->route('organizationSlug'))->value('requires_customer_confirmation') ? 'required' : 'nullable', 'email', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['customer_name' => 'nombre', 'customer_phone' => 'teléfono', 'customer_email' => 'email'];
    }

    protected function getRedirectUrl(): string
    {
        // A failed POST returns to a GET form; personal data stays in the session.
        $fields = ['branch_id', 'service_id', 'staff_member_id', 'date', 'time'];
        $selection = $this->validator->errors()->hasAny($fields) ? [] : $this->only($fields);

        return route('booking.show', ['organizationSlug' => $this->route('organizationSlug')] + $selection);
    }
}
