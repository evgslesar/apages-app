<?php

namespace App\Models;

use App\Services\LandingCacheInvalidator;
use Database\Factories\StoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Story extends Model
{
    /** @use HasFactory<StoryFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(function (Story $story): void {
            LandingCacheInvalidator::forStory($story);
        });

        static::deleted(function (Story $story): void {
            LandingCacheInvalidator::forStory($story);
        });
    }

    /** @return BelongsTo<Vertical, $this> */
    public function vertical(): BelongsTo
    {
        return $this->belongsTo(Vertical::class);
    }

    /** @return HasMany<Landing, $this> */
    public function landings(): HasMany
    {
        return $this->hasMany(Landing::class);
    }

    /** @return HasMany<Landing, $this> */
    public function whitepageLandings(): HasMany
    {
        return $this->hasMany(Landing::class, 'whitepage_story_id');
    }
}
