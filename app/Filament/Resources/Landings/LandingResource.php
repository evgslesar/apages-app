<?php

namespace App\Filament\Resources\Landings;

use App\Filament\Resources\Concerns\ProtectsReferencedRecords;
use App\Filament\Resources\Landings\Pages\CreateLanding;
use App\Filament\Resources\Landings\Pages\EditLanding;
use App\Filament\Resources\Landings\Pages\ListLandings;
use App\Models\Component;
use App\Models\Landing;
use App\Models\Offer;
use App\Models\Story;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class LandingResource extends Resource
{
    use ProtectsReferencedRecords;

    protected static ?int $navigationSort = 6;

    protected static function deletionBlockingRelationships(): array
    {
        return ['leads'];
    }

    protected static ?string $model = Landing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function form(Schema $schema): Schema
    {
        $componentFields = [];

        foreach (Component::MARKERS as $marker => $type) {
            $componentFields[] = Select::make('components_map.'.$marker)
                ->label('[['.$marker.']]')
                ->options(fn (Get $get): array => static::componentOptions($get, $type))
                ->searchable()
                ->disabled(fn (Get $get): bool => blank($get('offer_id')))
                ->dehydrateStateUsing(fn (mixed $state): ?int => filled($state) ? (int) $state : null);
        }

        return $schema->components([
            Select::make('offer_id')->relationship('offer', 'name')->searchable()->preload()->required()->live()
                ->afterStateUpdated(function (Set $set): void {
                    $set('story_id', null);
                    $set('whitepage_story_id', null);
                    $set('components_map', self::emptyComponentMap());
                }),
            Select::make('story_id')->options(fn (Get $get): array => static::storyOptions($get))
                ->searchable()->required()->disabled(fn (Get $get): bool => blank($get('offer_id'))),
            TextInput::make('slug')->required()->maxLength(255)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true),
            TextInput::make('domain')->maxLength(255)->unique(ignoreRecord: true)
                ->regex('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i')
                ->helperText('Optional hostname without a scheme or path, for example example.com.')
                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? mb_strtolower($state) : null),
            ...$componentFields,
            Select::make('loading_mode')->options(Landing::LOADING_MODES)->required()->default('instant')->live()
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    if ($state !== 'whitepage_swap') {
                        $set('whitepage_story_id', null);
                    }
                    $set('loading_config', $state === 'chunks_timer' ? ['delay_ms' => 3000] : []);
                }),
            TextInput::make('loading_config.delay_ms')->label('Chunk delay (milliseconds)')
                ->integer()->minValue(100)->maxValue(600000)->default(3000)
                ->visible(fn (Get $get): bool => $get('loading_mode') === 'chunks_timer')->required()
                ->dehydrateStateUsing(fn (mixed $state): int => (int) $state),
            Select::make('whitepage_story_id')->label('Whitepage story')
                ->options(fn (Get $get): array => static::storyOptions($get))->searchable()
                ->visible(fn (Get $get): bool => $get('loading_mode') === 'whitepage_swap')->required(),
            Toggle::make('obfuscation_enabled')->default(false),
            TextInput::make('obfuscation_seed')->maxLength(64)->helperText('Generated automatically when obfuscation is enabled.'),
            DateTimePicker::make('compiled_at')->disabled()->dehydrated(false),
        ]);
    }

    /** @return array<string, null> */
    public static function emptyComponentMap(): array
    {
        return array_fill_keys(array_keys(Component::MARKERS), null);
    }

    private static function verticalId(Get $get): ?int
    {
        return Offer::query()->whereKey($get('offer_id'))->value('vertical_id');
    }

    /** @return array<int, string> */
    public static function storyOptions(Get $get): array
    {
        $verticalId = self::verticalId($get);

        return $verticalId === null ? [] : Story::query()->where('vertical_id', $verticalId)
            ->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public static function componentOptions(Get $get, string $type): array
    {
        $verticalId = self::verticalId($get);

        return $verticalId === null ? [] : Component::query()->where('type', $type)->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query->where('vertical_id', $verticalId)->orWhereNull('vertical_id'))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordTitleAttribute('slug')
            ->columns([
                TextColumn::make('offer.name')
                    ->searchable(),
                TextColumn::make('story.name')
                    ->searchable(),
                TextColumn::make('slug')
                    ->searchable(),
                TextColumn::make('domain')
                    ->searchable(),
                IconColumn::make('obfuscation_enabled')
                    ->boolean(),
                TextColumn::make('obfuscation_seed')
                    ->searchable(),
                TextColumn::make('compiled_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('loading_mode')
                    ->searchable(),
                TextColumn::make('whitepageStory.name')
                    ->searchable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('loading_mode')->options(Landing::LOADING_MODES)])
            ->recordActions([
                Action::make('reuniqualize')
                    ->label('Переуникализировать')
                    ->icon(Heroicon::OutlinedSparkles)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (Landing $record): bool => $record->obfuscation_enabled)
                    ->action(function (Landing $record): void {
                        $record->update(['obfuscation_seed' => Str::random(32)]);
                    })
                    ->successNotificationTitle('Seed обновлён, кэш сброшен'),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLandings::route('/'),
            'create' => CreateLanding::route('/create'),
            'edit' => EditLanding::route('/{record}/edit'),
        ];
    }
}
