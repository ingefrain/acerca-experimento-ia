<?php

namespace App\Http\Requests;

use App\Models\Subscription;
use Illuminate\Validation\Rule;

class UpdateSubscriptionRequest extends FoundationRequest
{
    public function rules(): array
    {
        $start = $this->route('subscription')->starts_at->setTimezone(config('acerca.timezone'))->toDateString();

        return ['status' => ['required', Rule::in(array_keys(Subscription::STATUSES))],
            'renews_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$start], 'ends_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$start], 'notes' => ['nullable', 'string', 'max:5000']];
    }
}
