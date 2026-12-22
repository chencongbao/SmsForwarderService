<?php

return [
    'url' => env('SMS_FORWARDER_URL', env('APP_URL')),
    'heartbeat_seconds' => 900,
    'offline_minutes' => 45,
    'retention_days' => 30,
];
