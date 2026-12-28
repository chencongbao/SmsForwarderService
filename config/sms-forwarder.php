<?php

return [
    'url' => env('SMS_FORWARDER_URL', env('APP_URL')),
    // Comma-separated, operator-verified distribution hostnames, without schemes or paths.
    'distribution_hosts' => explode(',', env('SMS_FORWARDER_DISTRIBUTION_HOSTS', '')),
    'app_label' => env('SMS_FORWARDER_APP_LABEL', '转发服务'),
    'product' => env('SMS_FORWARDER_PRODUCT', ''),
    'package' => env('SMS_FORWARDER_PACKAGE', ''),
    'webhook_lookup_token' => env('SMS_FORWARDER_WEBHOOK_LOOKUP_TOKEN'),
    'menu_in_helpers' => false,
    'heartbeat_seconds' => 60,
    'offline_minutes' => 5,
    'retention_days' => 30,
];
