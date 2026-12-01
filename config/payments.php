<?php

return [
    /*
    | Card type lookup (credit or debit) from the first six digits of a card, for the credit card rules.
    | Answers are kept in the card_bins table, so each prefix is only looked up once.
    |   binlist: the free binlist.net service (rate limited: fine to start with, not for a busy platform)
    |   http:    any paid BIN service: BIN_LOOKUP_URL with {bin} in it, BIN_LOOKUP_KEY sent as a Bearer token
    |   none:    only the card_bins table (import a dataset with php artisan cards:import-bins)
    */
    'bin_lookup' => [
        'driver' => env('BIN_LOOKUP_DRIVER', 'binlist'),
        'url' => env('BIN_LOOKUP_URL'),
        'key' => env('BIN_LOOKUP_KEY'),
        'timeout' => (int) env('BIN_LOOKUP_TIMEOUT', 4),
    ],

    /*
    | The voluntary Code of Good Practice for Prize Draw Operators (DCMS): no credit cards on instant-win
    | competitions, and no more than this much a month on credit cards per player.
    */
    'credit_card_monthly_limit_pence' => 25000,

    /*
    | RaffleLabs' own Cashflows account, used to bill operators (App\Billing). Separate from operators' accounts.
    */
    'rafflelabs_cashflows' => [
        'configuration_id' => env('RAFFLELABS_CASHFLOWS_CONFIGURATION_ID'),
        'api_key' => env('RAFFLELABS_CASHFLOWS_API_KEY'),
        'environment' => env('RAFFLELABS_CASHFLOWS_ENVIRONMENT', 'integration'),
    ],
];
