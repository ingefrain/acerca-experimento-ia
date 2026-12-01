<?php

namespace App\Http\Requests;

use App\Models\Subscription;
use Illuminate\Validation\Rule;

class StoreSubscriptionRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'trial_offer_plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'amount' => ['prohibited'], 'currency' => ['prohibited'],
            'previous_selection_id' => ['nullable', 'integer'], 'change_reason' => ['required_with:previous_selection_id', 'string', 'max:500'],
            'confirm_replacement' => ['exclude_without:previous_selection_id', 'required', 'accepted'],
            'status' => ['required', Rule::in($this->user()->isCommercialExecutive() ? ['trial', 'active'] : array_keys(Subscription::STATUSES))],
            'starts_at' => ['required', 'date_format:Y-m-d'], 'renews_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'ends_at' => ['prohibited'], 'notes' => ['nullable', 'string', 'max:5000']];
    }
}
