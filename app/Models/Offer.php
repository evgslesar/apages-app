<?php

namespace App\Models;

use App\Services\LandingCacheInvalidator;
use Database\Factories\OfferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    /** @use HasFactory<OfferFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['network_config'];

    protected static function booted(): void
    {
        static::saved(function (Offer $offer): void {
            LandingCacheInvalidator::forOffer($offer);
        });

        static::deleted(function (Offer $offer): void {
            LandingCacheInvalidator::forOffer($offer);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'network_config' => 'array',
            'price_old' => 'decimal:2',
            'price_new' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Vertical, $this> */
    public function vertical(): BelongsTo
    {
        return $this->belongsTo(Vertical::class);
    }

    /** @return BelongsTo<AffiliateNetwork, $this> */
    public function affiliateNetwork(): BelongsTo
    {
        return $this->belongsTo(AffiliateNetwork::class);
    }

    /** @return HasMany<Landing, $this> */
    public function landings(): HasMany
    {
        return $this->hasMany(Landing::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
