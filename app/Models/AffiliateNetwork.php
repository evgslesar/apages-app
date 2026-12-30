<?php

namespace App\Models;

use Database\Factories\AffiliateNetworkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AffiliateNetwork extends Model
{
    /** @use HasFactory<AffiliateNetworkFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['config'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['config' => 'array', 'is_active' => 'boolean'];
    }

    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }
}
