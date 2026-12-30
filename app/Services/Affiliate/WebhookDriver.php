<?php

namespace App\Services\Affiliate;

use App\Contracts\AffiliateDriverInterface;
use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WebhookDriver implements AffiliateDriverInterface
{
    public function send(Lead $lead): array
    {
        $networkConfig = $lead->offer->affiliateNetwork->config;
        $offerConfig = $lead->offer->network_config;

        $url = data_get($offerConfig, 'webhook_url');
        $url = is_string($url) && $url !== '' ? $url : data_get($networkConfig, 'base_url');

        if (! is_string($url) || ! $this->isHttpUrl($url)) {
            return $this->failure('No valid webhook URL configured');
        }

        $externalOfferId = data_get($offerConfig, 'external_offer_id');

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->acceptJson()
                ->post($url, [
                    'name' => $lead->name,
                    'phone' => $lead->phone,
                    'ip' => $lead->ip,
                    'subid' => $lead->subid,
                    'offer_id' => is_scalar($externalOfferId) ? $externalOfferId : null,
                ]);
        } catch (ConnectionException $exception) {
            return $this->failure($exception->getMessage());
        }

        $json = $response->json();
        $responseData = is_array($json) ? $json : ['raw' => $response->body()];
        $externalId = $responseData['id'] ?? $responseData['order_id'] ?? null;
        $externalId = is_scalar($externalId) ? (string) $externalId : null;

        return [
            'success' => $response->successful(),
            'external_id' => $externalId,
            'response' => $responseData,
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

    private function isHttpUrl(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true);
    }
}
