<?php

$settings = require base_path('vendor/laravel/reverb/config/reverb.php');
$settings['apps']['apps'][0]['allowed_origins'] = [parse_url(env('APP_URL'), PHP_URL_HOST)];

return $settings;
