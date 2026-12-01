<?php

return [
    // Local DA-01B interfaces remain opt-in. Existing global identifiers keep working.
    'enabled' => (bool) env('IDENTITY_ENABLED', false),
    'recovery_reviewers' => [],
    'invitation_email_minutes' => 1440,
    'invitation_qr_minutes' => 10,
];
