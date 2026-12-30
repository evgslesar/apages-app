<?php

namespace App\Services\Affiliate;

use App\Contracts\AffiliateDriverInterface;
use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sends leads to the Shakes.pro order API.
 *
 * Shakes.pro issues the actual order.php receiver through a personal manager and
 * occasionally moves the intake domain, so the endpoint lives in the network
 * config (`base_url`) and falls back to the public API URL. The API key is
 * passed as a query parameter and `l=1` asks for a JSON body.
 */
class ShakesProDriver implements AffiliateDriverInterface
{
    private const DEFAULT_ENDPOINT = 'http://shakes.pro/?r=/api/order/in';

    /** @var list<string> */
    private const SUCCESS_STATUSES = ['ok', 'success'];

    public function send(Lead $lead): array
    {
        $offer = $lead->offer;
        $networkConfig = $this->toArray($offer->affiliateNetwork->config);
        $offerConfig = $this->toArray($offer->network_config);

        $endpoint = $this->stringValue($networkConfig, 'base_url');

        if ($endpoint === '') {
            $endpoint = self::DEFAULT_ENDPOINT;
        }

        if (! $this->isHttpUrl($endpoint)) {
            return $this->failure('No valid Shakes.pro endpoint configured');
        }

        $apiKey = $this->stringValue($networkConfig, 'api_key');
        $offerId = $this->stringValue($offerConfig, 'offer_id');
        $streamCode = $this->stringValue($offerConfig, 'stream_code');

        if ($apiKey === '' || $offerId === '' || $streamCode === '') {
            return $this->failure('Shakes.pro requires api_key, offer_id, and stream_code');
        }

        $extra = $this->toArray($lead->extra_data);

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->connectTimeout(5)
                ->post($this->endpointWithKey($endpoint, $apiKey), [
                    'countryCode' => strtoupper((string) $offer->geo),
                    'createdAt' => $lead->created_at?->format('Y-m-d H:i:s') ?? now()->format('Y-m-d H:i:s'),
                    'ip' => $lead->ip ?? '127.0.0.1',
                    'landingUrl' => $this->stringValue($offerConfig, 'landing_url'),
                    'name' => $lead->name ?? 'Client',
                    'offerId' => $offerId,
                    'phone' => $lead->phone,
                    'referrer' => $this->stringValue($extra, 'referrer'),
                    'streamCode' => $streamCode,
                    'userAgent' => (string) $lead->user_agent,
                    'sub1' => (string) $lead->subid,
                    'sub2' => $this->stringValue($extra, 'sub2'),
                    'sub3' => $this->stringValue($extra, 'sub3'),
                    'sub4' => $this->stringValue($extra, 'sub4'),
                ]);
        } catch (ConnectionException $exception) {
            return $this->failure($exception->getMessage());
        }

        $json = $response->json();
        $body = is_array($json) ? $json : ['raw' => $response->body()];

        $status = strtolower($this->stringValue($body, 'status'));
        $externalId = $body['id'] ?? $body['order_id'] ?? null;

        return [
            'success' => $response->successful() && in_array($status, self::SUCCESS_STATUSES, true),
            'external_id' => is_scalar($externalId) ? (string) $externalId : null,
            'response' => $body,
        ];
    }

    /**
     * @return array{success: false, external_id: null, response: array{error: string}}
     */
    private function failure(string $message): array
    {
        return [
            'success' => false,
            'external_id' => null,
            'response' => ['error' => $message],
        ];
    }

    private function endpointWithKey(string $endpoint, string $apiKey): string
    {
        $separator = str_contains($endpoint, '?') ? '&' : '?';

        return $endpoint.$separator.http_build_query([
            'key' => $apiKey,
            'l' => 1,
        ]);
    }

    /**
     * JSON columns are cast to arrays by Eloquent, but larastan reads the
     * `casts()` docblock and reports them as strings, so normalize defensively.
     *
     * @return array<array-key, mixed>
     */
    private function toArray(mixed $config): array
    {
        return is_array($config) ? $config : [];
    }

    private function stringValue(mixed $config, string $key): string
    {
        $value = data_get($config, $key);

        return is_scalar($value) ? (string) $value : '';
    }

    private function isHttpUrl(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true);
    }
}
