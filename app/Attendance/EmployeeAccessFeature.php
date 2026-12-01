<?php

namespace App\Attendance;

final class EmployeeAccessFeature
{
    public static function enabled(): bool
    {
        return LaborRuntime::allowed() && config('attendance.enabled') === true;
    }

    public static function organizations(): array
    {
        return self::enabled() ? array_values(array_filter(array_merge(config('attendance.organization_ids', []), LocalAcceptance::organizations()),
            fn ($id) => is_int($id) && $id > 0)) : [];
    }

    public static function allows(int $organizationId): bool
    {
        return in_array($organizationId, self::organizations(), true);
    }
}
