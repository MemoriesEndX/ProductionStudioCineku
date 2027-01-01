<?php

return [
    'paths' => ['api/*', 'sanctum/*', 'broadcasting/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [env('APP_URL')],
    'allowed_headers' => ['*'],
    'supports_credentials' => true,
];
