<?php

return [
    'url' => env('SMS_FORWARDER_URL', env('APP_URL')),
    'menu_in_helpers' => false,
    'owner_column' => 'owner_id',
    'heartbeat_seconds' => 900,
    'offline_minutes' => 45,
    'retention_days' => 30,
];
