<?php

namespace App\Models;

use App\Services\LandingCacheInvalidator;
use Database\Factories\ComponentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Component extends Model
{
    /** @use HasFactory<ComponentFactory> */
    use HasFactory;

    public const TYPES = [
        'header' => 'Header',
        'footer' => 'Footer',
        'order_form' => 'Order form',
        'comments' => 'Comments',
        'custom' => 'Custom',
    ];

    public const MARKERS = [
        'HEADER' => 'header',
        'FOOTER' => 'footer',
        'ORDER_FORM' => 'order_form',
        'COMMENTS' => 'comments',
        'CUSTOM' => 'custom',
    ];

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(function (Component $component): void {
            LandingCacheInvalidator::forComponent($component);
        });

        static::deleted(function (Component $component): void {
            LandingCacheInvalidator::forComponent($component);
        });
    }

    /** @return BelongsTo<Vertical, $this> */
    public function vertical(): BelongsTo
    {
        return $this->belongsTo(Vertical::class);
    }
}
