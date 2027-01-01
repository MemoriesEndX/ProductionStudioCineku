<?php

$local = in_array(env('APP_ENV'), ['local', 'testing'], true);

return [
    'mailer' => env('MAIL_MAILER', 'smtp'),
    'host' => env('MAIL_HOST', $local ? 'mailpit' : 'localhost'),
    'port' => env('MAIL_PORT', $local ? 1025 : 587),
    'from' => env('MAIL_FROM_ADDRESS', 'studio@cineku.test'),
    'password_min' => max(12, (int) env('PASSWORD_MIN_LENGTH', 12)),
    'invitation_hours' => max(1, (int) env('INVITATION_HOURS', 48)),
];
