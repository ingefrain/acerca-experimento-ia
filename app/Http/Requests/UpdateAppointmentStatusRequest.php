<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use Illuminate\Validation\Rule;

class UpdateAppointmentStatusRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['status' => ['required', Rule::in(array_keys(Appointment::STATUSES))]];
    }
}
