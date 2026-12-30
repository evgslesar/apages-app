<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\Affiliate\ShakesProDriver;
use App\Services\Affiliate\WebhookDriver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class SendLeadToNetworkJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public Lead $lead) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(WebhookDriver $webhookDriver): void
    {
        $lead = $this->lead->fresh();

        if (! $lead instanceof Lead) {
            return;
        }

        $lead->loadMissing('offer.affiliateNetwork');
        $lead->increment('attempts');

        $driverName = $lead->offer->affiliateNetwork->driver;

        $driver = match ($driverName) {
            'shakes', 'shakes_pro' => new ShakesProDriver,
            // New networks are added here: 'leadrock' => new LeadRockDriver(),
            default => $webhookDriver,
        };

        $result = $driver->send($lead);

        $lead->update([
            'status' => $result['success'] ? 'sent' : 'failed',
            'external_id' => $result['external_id'],
            'network_response' => $result['response'],
        ]);

        if (! $result['success']) {
            throw new RuntimeException('Affiliate network rejected lead #'.$lead->id);
        }
    }
}
