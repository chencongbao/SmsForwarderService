<?php

return [
    'url' => env('SMS_FORWARDER_URL', env('APP_URL')),
    // Comma-separated, operator-verified distribution hostnames, without schemes or paths.
    'distribution_hosts' => explode(',', env('SMS_FORWARDER_DISTRIBUTION_HOSTS', 'apps.phelotto.com')),
    'webhook_lookup_token' => env('SMS_FORWARDER_WEBHOOK_LOOKUP_TOKEN'),
    'menu_in_helpers' => false,
    'owner_column' => 'owner_id',
    'heartbeat_seconds' => 60,
    'offline_minutes' => 5,
    'retention_days' => 30,
];
