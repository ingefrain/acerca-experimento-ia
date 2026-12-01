<?php

return [
    'security_management_enabled' => (bool) env('ATTENDANCE_SECURITY_MANAGEMENT_ENABLED', false),
    // Opt-in only. DEMO additionally requires its exact domain/database identity.
    'enabled' => (bool) env('ATTENDANCE_ENABLED', false),
    'labor_enabled' => (bool) env('ATTENDANCE_LABOR_ENABLED', false),
    'portal_enabled' => (bool) env('ATTENDANCE_PORTAL_ENABLED', false), // 5.03: explicit opt-in, no new authority.
    'privacy_enabled' => (bool) env('ATTENDANCE_PRIVACY_ENABLED', false),
    'binding_enabled' => (bool) env('ATTENDANCE_BINDING_ENABLED', false),
    'centers_enabled' => (bool) env('ATTENDANCE_CENTERS_ENABLED', false),
    'geolocation_enabled' => (bool) env('ATTENDANCE_GEOLOCATION_ENABLED', false),
    'terminals_enabled' => (bool) env('ATTENDANCE_TERMINALS_ENABLED', false),
    'schedules_enabled' => (bool) env('ATTENDANCE_SCHEDULES_ENABLED', false),
    'offline_enabled' => (bool) env('ATTENDANCE_OFFLINE_ENABLED', false),
    'collective_enabled' => (bool) env('ATTENDANCE_COLLECTIVE_ENABLED', false),
    'offline_hours' => 12, // Development/acceptance default; per preparation maximum 24.
    'incidents_enabled' => (bool) env('ATTENDANCE_INCIDENTS_ENABLED', false),
    'journeys_enabled' => (bool) env('ATTENDANCE_JOURNEYS_ENABLED', false),
    'marking_enabled' => (bool) env('ATTENDANCE_MARKING_ENABLED', false),
    'demo_enabled' => (bool) env('ATTENDANCE_DEMO_ENABLED', false),
    'organization_ids' => array_values(array_map('intval', array_filter(explode(',', (string) env('ATTENDANCE_ORGANIZATION_IDS', '')), fn ($id) => ctype_digit(trim($id)) && (int)$id > 0))),
];
