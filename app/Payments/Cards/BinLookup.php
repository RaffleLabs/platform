<?php

namespace App\Payments\Cards;

use App\Models\CardBin;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Whether a card is credit or debit, from its first six digits. Known prefixes come from the card_bins table;
 * anything new is asked of the configured data source (config/payments.php) once and remembered. When nothing
 * can be found the answer is null ("don't know"), never a guess.
 */
class BinLookup
{
    /** How long a "don't know" is remembered before we ask again. */
    private const RETRY_UNKNOWN_AFTER_DAYS = 7;

    public function funding(?string $bin): ?string
    {
        $bin = preg_replace('/\D/', '', (string) $bin);
        if (strlen($bin) < 6) {
            return null;
        }
        $bin = substr($bin, 0, 6);

        $known = CardBin::find($bin);
        if ($known && ($known->funding !== null || $known->updated_at?->gt(now()->subDays(self::RETRY_UNKNOWN_AFTER_DAYS)))) {
            return $known->funding;
        }

        $found = $this->ask($bin);
        if ($found === null) {
            return $known?->funding;
        }
        CardBin::updateOrCreate(['bin' => $bin], $found);

        return $found['funding'];
    }

    /** @return array{funding: ?string, scheme: ?string, issuer: ?string, country: ?string, source: string}|null */
    private function ask(string $bin): ?array
    {
        $config = config('payments.bin_lookup');
        $driver = $config['driver'] ?? 'none';
        if ($driver === 'none') {
            return null;
        }

        try {
            if ($driver === 'binlist') {
                $res = Http::timeout($config['timeout'] ?? 4)->withHeaders(['Accept-Version' => '3'])->get("https://lookup.binlist.net/{$bin}");
            } elseif ($driver === 'http' && ! empty($config['url'])) {
                $res = Http::timeout($config['timeout'] ?? 4)->withToken((string) ($config['key'] ?? ''))->acceptJson()->get(str_replace('{bin}', $bin, $config['url']));
            } else {
                return null;
            }
        } catch (Throwable $e) {
            Log::info('Card type lookup unavailable', ['error' => $e->getMessage()]);

            return null;
        }

        if ($res->status() === 404) {
            return ['funding' => null, 'scheme' => null, 'issuer' => null, 'country' => null, 'source' => $driver];
        }
        if (! $res->successful()) {
            return null; // rate limited or down: ask again next time
        }
        $d = (array) $res->json();
        $funding = CardDetails::normaliseFunding($d['type'] ?? $d['funding'] ?? $d['card_type'] ?? $d['cardType'] ?? $d['funding_type'] ?? null);
        if (($d['prepaid'] ?? false) === true) {
            $funding = 'prepaid';
        }

        return [
            'funding' => $funding,
            'scheme' => isset($d['scheme']) ? substr((string) $d['scheme'], 0, 30) : null,
            'issuer' => isset($d['bank']['name']) ? substr((string) $d['bank']['name'], 0, 120) : (isset($d['issuer']) && is_string($d['issuer']) ? substr($d['issuer'], 0, 120) : null),
            'country' => isset($d['country']['alpha2']) ? substr((string) $d['country']['alpha2'], 0, 2) : null,
            'source' => $driver,
        ];
    }
}
