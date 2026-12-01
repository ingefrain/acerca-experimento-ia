<?php

namespace App\Http\Requests;

class WeeklyScheduleRequest extends FoundationRequest
{
    public function rules(): array
    {
        return self::scheduleRules();
    }

    public static function scheduleRules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer'],
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'closed' => ['sometimes', 'boolean'],
            'replace_existing' => ['sometimes', 'boolean'],
            'ranges' => ['exclude_if:closed,1', 'required', 'array', 'min:1', 'max:12'],
            'ranges.*.start_time' => ['required', 'date_format:H:i'],
            'ranges.*.end_time' => ['required', 'date_format:H:i', 'after:ranges.*.start_time'],
            'ranges.*.break_start' => ['nullable', 'required_with:ranges.*.break_end', 'date_format:H:i'],
            'ranges.*.break_end' => ['nullable', 'required_with:ranges.*.break_start', 'date_format:H:i'],
        ];
    }
}
