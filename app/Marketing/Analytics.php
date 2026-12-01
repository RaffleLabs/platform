<?php

namespace App\Marketing;

/**
 * The marketing site's analytics settings for the browser (config/platform.php → analytics). Null when analytics
 * are off: no provider, or a provider without the details it needs. Nothing is loaded or sent then.
 */
class Analytics
{
    /** @return array{provider: string, consent: string, domain?: string, script?: string}|null */
    public static function config(): ?array
    {
        $c = config('platform.analytics');
        $consent = $c['consent'] === 'optout' ? 'optout' : 'optin';

        return match ($c['provider']) {
            'plausible' => $c['plausible_domain'] ? ['provider' => 'plausible', 'consent' => $consent, 'domain' => $c['plausible_domain'], 'script' => $c['plausible_script']] : null,
            default => null,
        };
    }
}
