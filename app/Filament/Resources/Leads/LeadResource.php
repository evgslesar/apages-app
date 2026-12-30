<?php

namespace App\Filament\Resources\Leads;

use App\Filament\Forms\Components\JsonTextarea;
use App\Filament\Resources\Leads\Pages\CreateLead;
use App\Filament\Resources\Leads\Pages\EditLead;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Models\Landing;
use App\Models\Lead;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LeadResource extends Resource
{
    protected static ?int $navigationSort = 7;

    protected static ?string $model = Lead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('landing_id')
                    ->relationship('landing', 'slug')->searchable()->preload()->required()->live()
                    ->afterStateUpdated(fn (Set $set, mixed $state) => $set('offer_id', Landing::query()->whereKey($state)->value('offer_id'))),
                Select::make('offer_id')
                    ->relationship('offer', 'name', modifyQueryUsing: fn (Builder $query, Get $get): Builder => $query
                        ->whereKey(Landing::query()->whereKey($get('landing_id'))->value('offer_id')))
                    ->searchable()->preload()->required(),
                TextInput::make('name')
                    ->required()->maxLength(255),
                TextInput::make('phone')
                    ->tel()->maxLength(32)
                    ->required(),
                TextInput::make('ip')->rules(['nullable', 'ip']),
                Textarea::make('user_agent')
                    ->columnSpanFull(),
                TextInput::make('subid')->maxLength(255),
                JsonTextarea::make('extra_data')
                    ->columnSpanFull(),
                Select::make('status')->options(Lead::STATUSES)
                    ->required()
                    ->default('pending'),
                TextInput::make('external_id')->maxLength(255),
                JsonTextarea::make('network_response')
                    ->columnSpanFull(),
                TextInput::make('attempts')
                    ->required()
                    ->integer()->minValue(0)->maxValue(4294967295)
                    ->default(0),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('landing.slug')
                    ->searchable(),
                TextColumn::make('offer.name')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('phone')
                    ->searchable(),
                TextColumn::make('ip')
                    ->searchable(),
                TextColumn::make('subid')
                    ->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        default => 'warning',
                    })
                    ->searchable(),
                TextColumn::make('external_id')
                    ->searchable(),
                TextColumn::make('attempts')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('status')->options(Lead::STATUSES)])
            ->recordActions([
                Action::make('retry')
                    ->label('Повторить')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->visible(fn (Lead $record): bool => $record->status === 'failed')
                    ->requiresConfirmation()
                    ->action(function (Lead $record): void {
                        $record->retry();
                    })
                    ->successNotificationTitle('Лид поставлен в очередь на повторную отправку'),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('retrySelected')
                        ->label('Повторить отправку (Failed)')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            /** @var Collection<int, Lead> $records */
                            $records
                                ->filter(fn (Lead $lead): bool => $lead->status === 'failed')
                                ->each(function (Lead $lead): void {
                                    $lead->retry();
                                });
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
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
            'index' => ListLeads::route('/'),
            'create' => CreateLead::route('/create'),
            'edit' => EditLead::route('/{record}/edit'),
        ];
    }
}
