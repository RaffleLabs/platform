<?php

return [
    // Operators get a free address at {slug}.{root_domain}; the dashboard lives at app_host.
    'root_domain' => env('PLATFORM_ROOT_DOMAIN', 'rafflelabs.test'),
    'app_host' => env('PLATFORM_APP_HOST', 'app.rafflelabs.test'),
    'marketing_host' => env('PLATFORM_MARKETING_HOST', 'rafflelabs.test'),
    'currency' => 'GBP',

    // Where rafflelabs.co.uk's contact, demo, payments, licensing and funding forms are emailed.
    'enquiries_to' => env('PLATFORM_ENQUIRIES_TO', 'info@rafflelabs.co.uk'),

    // Staging and test copies: ask search engines not to index anything (see KeepOutOfSearch).
    // The shortest time allowed between a competition opening and its draw (Voluntary Code 1.9).
    'min_draw_hours' => (int) env('PLATFORM_MIN_DRAW_HOURS', 24),
    // Competitions with instant wins may never be more than half of those running (Voluntary Code 1.10).
    'instant_win_share_rule' => (bool) env('PLATFORM_INSTANT_WIN_SHARE_RULE', true),

    'noindex' => (bool) env('PLATFORM_NOINDEX', false),

    // The Caddy edge server(s) in front of operators' sites (deploy/README.md), comma-separated. Requests from these
    // addresses may say they arrived over https. Empty: no proxy is trusted.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

    // RaffleLabs staff (super-admin) must sign in with an authenticator app as well as their password.
    'require_admin_two_factor' => (bool) env('PLATFORM_REQUIRE_ADMIN_2FA', true),

    // Errors are emailed here (at most one email per distinct error every 30 minutes). Empty: not emailed.
    'error_alert_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('PLATFORM_ERROR_ALERT_EMAILS', ''))))),

    // The marketing site's real address. `php artisan platform:launch-check` fails in production if
    // marketing_host isn't this, or if noindex is on.
    'live_marketing_host' => 'rafflelabs.co.uk',

    // Organization schema extras on the marketing site (left out while empty): a public phone number, and the
    // company's profiles elsewhere (LinkedIn, Facebook, Instagram, Companies House…) as a comma-separated list.
    'company_phone' => env('COMPANY_PHONE'),
    'company_profiles' => array_values(array_filter(array_map('trim', explode(',', (string) env('COMPANY_PROFILES', ''))))),

    // Google Search Console's HTML-tag verification code (the content="…" value), printed on the marketing site.
    'google_site_verification' => env('GOOGLE_SITE_VERIFICATION'),

    /*
    | Analytics for the marketing site (never storefronts or the dashboard). Off until a provider is set.
    |  - provider: null (off) or 'plausible'. Events are sent through window.rlTrack in marketing.ts, so another
    |    provider only needs an adapter there.
    |  - consent: 'optin' (nothing loads until the visitor accepts) or 'optout' (cookieless statistics run until
    |    the visitor switches them off in Cookie settings). Check with your solicitor which applies.
    */
    'analytics' => [
        'provider' => env('ANALYTICS_PROVIDER'),
        'consent' => env('ANALYTICS_CONSENT', 'optin'),
        'plausible_domain' => env('PLAUSIBLE_DOMAIN'),
        'plausible_script' => env('PLAUSIBLE_SCRIPT', 'https://plausible.io/js/script.js'),
    ],

    // How operators' sites are addressed in links and emails (http and a port only for local development).
    'site_scheme' => env('PLATFORM_SITE_SCHEME', 'https'),
    'site_port' => env('PLATFORM_SITE_PORT'),

    // Custom domains: what an operator's DNS must point at (App\Domains\DomainVerifier).
    'domains' => [
        'cname_target' => env('PLATFORM_CNAME_TARGET', 'sites.rafflelabs.co.uk'),
        'ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('PLATFORM_SITE_IPS', ''))))),
    ],

    // Times are stored in UTC (APP_TIMEZONE) and shown and entered in UK time.
    'timezone' => 'Europe/London',

    // Where operators' images go (competition photos, logos).
    'media_disk' => env('PLATFORM_MEDIA_DISK', 'public'),

    // The platform's own database (users, operators, plans, sessions, queue): the app's default connection.
    'central_connection' => env('DB_CONNECTION', 'sqlite'),

    /*
    | Every operator has its own database for its competitions, customers, orders and Verity's draw tables
    | (Verity keeps one audit chain and set of guards per database, spec §19).
    |  - sqlite: one file per operator in `path` (local, tests, small installs)
    |  - mysql/mariadb: one database per operator named {prefix}{id}, created on the same server with the
    |    central connection's credentials (the user needs CREATE and TRIGGER, see Verity's INTEGRATION.md §1)
    */
    'operator_database' => [
        'driver' => env('OPERATOR_DB_DRIVER', 'sqlite'),
        'path' => (fn (string $p) => str_starts_with($p, '/') ? $p : base_path($p))(env('OPERATOR_DB_PATH', 'database/operators')),
        'prefix' => env('OPERATOR_DB_PREFIX', 'rl_op_'),
    ],
];
