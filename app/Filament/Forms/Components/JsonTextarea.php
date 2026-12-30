<?php

namespace App\Filament\Forms\Components;

use Closure;
use Filament\Forms\Components\Textarea;
use Illuminate\Database\Eloquent\Model;

class JsonTextarea extends Textarea
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->rows(6)
            ->columnSpanFull()
            ->helperText('Enter a JSON object or array. Leave blank for no configuration.')
            ->afterStateHydrated(function (JsonTextarea $component, ?Model $record): void {
                $state = $record?->getAttribute($component->getName()) ?? $component->getState();
                $component->state(is_array($state)
                    ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    : $state);
            })
            ->rules([
                'nullable',
                'json',
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && ! is_array(json_decode($value, true))) {
                        $fail('The :attribute must be a JSON object or array.');
                    }
                },
            ])
            ->dehydrateStateUsing(fn (?string $state): ?array => filled($state)
                ? json_decode($state, true, flags: JSON_THROW_ON_ERROR)
                : null);
    }
}
