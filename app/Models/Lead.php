<?php

namespace App\Models;

use App\Jobs\SendLeadToNetworkJob;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory;

    public const STATUSES = ['pending' => 'Pending', 'sent' => 'Sent', 'failed' => 'Failed'];

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['extra_data' => 'array', 'network_response' => 'array', 'attempts' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Lead $lead): void {
            Validator::make([
                'landing_id' => $lead->landing_id,
                'offer_id' => $lead->offer_id,
            ], [
                'landing_id' => ['required', Rule::exists('landings', 'id')],
                'offer_id' => ['required', Rule::exists('landings', 'offer_id')->where('id', $lead->landing_id)],
            ])->validate();
        });
    }

    /** @return BelongsTo<Landing, $this> */
    public function landing(): BelongsTo
    {
        return $this->belongsTo(Landing::class);
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /**
     * Put a failed lead back into the sending queue.
     *
     * Shared by the row and bulk retry actions so the panel and the tests
     * cannot drift apart.
     */
    public function retry(): void
    {
        $this->update(['status' => 'pending']);

        SendLeadToNetworkJob::dispatch($this);
    }
}
