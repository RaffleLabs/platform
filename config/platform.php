<?php

return [
    // Operators get a free address at {slug}.{root_domain}; the dashboard lives at app_host.
    'root_domain' => env('PLATFORM_ROOT_DOMAIN', 'rafflelabs.test'),
    'app_host' => env('PLATFORM_APP_HOST', 'app.rafflelabs.test'),
    'marketing_host' => env('PLATFORM_MARKETING_HOST', 'rafflelabs.test'),
    'currency' => 'GBP',
];
