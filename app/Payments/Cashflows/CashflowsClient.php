<?php

namespace App\Payments\Cashflows;

use App\Payments\PaymentFailed;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Signed requests to the Cashflows Gateway API (developer.cashflows.com). Every request carries the account's
 * ConfigurationId and a Hash: SHA-512 of the API key followed by the exact request body (empty for a GET), as
 * upper-case hex like Cashflows' own examples. Used for operators' accounts (CashflowsGateway) and for
 * RaffleLabs' own account (App\Billing).
 */
class CashflowsClient
{
    public const HOSTS = [
        'integration' => 'https://gateway-int.cashflows.com/api/gateway',
        'production' => 'https://gateway.cashflows.com/api/gateway',
    ];

    /** @param  array{configuration_id?: ?string, api_key?: ?string, environment?: ?string}  $credentials */
    public function __construct(private array $credentials) {}

    public function isIntegration(): bool
    {
        return ($this->credentials['environment'] ?? 'integration') !== 'production';
    }

    /** @param  array<string, mixed>|null  $body */
    public function send(string $method, string $path, ?array $body = null): Response
    {
        $json = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $host = self::HOSTS[$this->credentials['environment'] ?? 'integration'] ?? self::HOSTS['integration'];
        try {
            return Http::withHeaders([
                'ConfigurationId' => (string) ($this->credentials['configuration_id'] ?? ''),
                'Hash' => strtoupper(hash('sha512', ($this->credentials['api_key'] ?? '').$json)),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(20)->withBody($json, 'application/json')->send($method, $host.'/'.ltrim($path, '/'));
        } catch (HttpClientException|TransferException $e) {
            Log::warning('Cashflows unreachable', ['path' => $path, 'error' => $e->getMessage()]);
            throw new PaymentFailed('The payment provider isn’t responding. Please try again in a moment.');
        }
    }

    public static function amount(int $pence): string
    {
        return number_format($pence / 100, 2, '.', '');
    }

    /**
     * Finds the first value under any of $keys anywhere in a response, including inside fields that hold JSON as
     * a string (Cashflows keeps acquirer details such as TruncatedCardNumber in one).
     *
     * @param  list<string>  $keys  compared case-insensitively
     */
    public static function find(mixed $data, array $keys): mixed
    {
        $keys = array_map('strtolower', $keys);
        $stack = [$data];
        while ($stack) {
            $node = array_shift($stack);
            if (is_string($node) && ($node[0] ?? '') === '{' && is_array($decoded = json_decode($node, true))) {
                $node = $decoded;
            }
            if (! is_array($node)) {
                continue;
            }
            foreach ($node as $key => $value) {
                if (is_string($key) && in_array(strtolower($key), $keys, true) && $value !== null && $value !== '' && ! is_array($value)) {
                    return $value;
                }
            }
            foreach ($node as $value) {
                if (is_array($value) || is_string($value)) {
                    $stack[] = $value;
                }
            }
        }

        return null;
    }
}
