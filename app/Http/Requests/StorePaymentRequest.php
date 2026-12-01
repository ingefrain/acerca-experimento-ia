<?php

namespace App\Http\Requests;

use App\Models\Payment;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('acerca.timezone'))->toDateString()],
            'payment_method' => ['required', Rule::in(array_keys(Payment::METHODS))], 'reference' => ['nullable', 'string', 'max:255'], 'concept' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'], 'idempotency_key' => ['required', 'uuid']];
    }
}
