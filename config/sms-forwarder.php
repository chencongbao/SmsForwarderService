<?php

return [
    'url' => env('SMS_FORWARDER_URL', env('APP_URL')),
    'menu_in_helpers' => false,
    'owner_column' => 'owner_id',
    'heartbeat_seconds' => 60,
    'offline_minutes' => 5,
    'retention_days' => 30,
];
