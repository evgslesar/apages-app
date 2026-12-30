<?php

namespace App\Models;

use App\Services\LandingCacheInvalidator;
use Database\Factories\LandingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * @property array<string, int|string|null>|null $components_map
 * @property array{delay_ms?: int}|null $loading_config
 */
class Landing extends Model
{
    /** @use HasFactory<LandingFactory> */
    use HasFactory;

    public const LOADING_MODES = [
        'instant' => 'Instant',
        'chunks_interaction' => 'Chunks on interaction',
        'chunks_timer' => 'Chunks on a timer',
        'whitepage_swap' => 'Whitepage swap',
    ];

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'components_map' => 'array',
            'loading_config' => 'array',
            'obfuscation_enabled' => 'boolean',
            'compiled_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Landing $landing): void {
            $landing->loading_mode ??= 'instant';
            $landing->validateConfiguration();
            $landing->components_map = array_map(
                fn (int|string|null $id): int => (int) $id,
                array_filter($landing->components_map ?? [], fn (int|string|null $id): bool => filled($id)),
            );

            if ($landing->loading_mode !== 'whitepage_swap') {
                $landing->whitepage_story_id = null;
            }

            if ($landing->loading_mode !== 'chunks_timer') {
                $landing->loading_config = null;
            }

            if ($landing->obfuscation_enabled && blank($landing->obfuscation_seed)) {
                $landing->obfuscation_seed = Str::random(32);
            }
        });

        static::saved(function (Landing $landing): void {
            LandingCacheInvalidator::forgetSlug($landing->slug);
            LandingCacheInvalidator::forgetDomain($landing->domain);

            if ($landing->wasChanged('slug')) {
                $previousSlug = $landing->getOriginal('slug');

                if (is_string($previousSlug) && $previousSlug !== '') {
                    LandingCacheInvalidator::forgetSlug($previousSlug);
                }
            }

            if ($landing->wasChanged('domain')) {
                $previousDomain = $landing->getOriginal('domain');

                if (is_string($previousDomain)) {
                    LandingCacheInvalidator::forgetDomain($previousDomain);
                }
            }
        });

        static::deleted(function (Landing $landing): void {
            LandingCacheInvalidator::forgetSlug($landing->slug);
            LandingCacheInvalidator::forgetDomain($landing->domain);
        });
    }

    private function validateConfiguration(): void
    {
        $verticalId = Offer::query()->whereKey($this->offer_id)->value('vertical_id');
        $storyRule = Rule::exists('stories', 'id')->where('vertical_id', $verticalId)->where('is_active', true);
        $rules = [
            'offer_id' => ['required', Rule::exists('offers', 'id')],
            'story_id' => ['required', $storyRule],
            'loading_mode' => ['required', Rule::in(array_keys(self::LOADING_MODES))],
            'components_map' => ['nullable', 'array:'.implode(',', array_keys(Component::MARKERS))],
        ];

        foreach (Component::MARKERS as $marker => $type) {
            $rules['components_map.'.$marker] = [
                'nullable',
                Rule::exists('components', 'id')->where(fn (QueryBuilder $query): QueryBuilder => $query
                    ->where('type', $type)
                    ->where('is_active', true)
                    ->where(fn (QueryBuilder $query): QueryBuilder => $query->where('vertical_id', $verticalId)->orWhereNull('vertical_id'))),
            ];
        }

        if ($this->loading_mode === 'whitepage_swap') {
            $rules['whitepage_story_id'] = ['required', $storyRule];
        }

        if ($this->loading_mode === 'chunks_timer') {
            $rules['loading_config'] = ['required', 'array:delay_ms'];
            $rules['loading_config.delay_ms'] = ['required', 'integer', 'min:100', 'max:600000'];
        }

        Validator::make([
            'offer_id' => $this->offer_id,
            'story_id' => $this->story_id,
            'components_map' => $this->components_map,
            'loading_mode' => $this->loading_mode,
            'whitepage_story_id' => $this->whitepage_story_id,
            'loading_config' => $this->loading_config,
        ], $rules)->validate();
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<Story, $this> */
    public function story(): BelongsTo
    {
        return $this->belongsTo(Story::class);
    }

    /** @return BelongsTo<Story, $this> */
    public function whitepageStory(): BelongsTo
    {
        return $this->belongsTo(Story::class, 'whitepage_story_id');
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
