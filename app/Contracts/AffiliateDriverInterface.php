<?php

namespace App\Contracts;

use App\Models\Lead;

interface AffiliateDriverInterface
{
    /**
     * Send a lead to an affiliate network.
     *
     * @return array{success: bool, external_id: string|null, response: array<string, mixed>}
     */
    public function send(Lead $lead): array;
}
