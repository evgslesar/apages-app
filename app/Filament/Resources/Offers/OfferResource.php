<?php

namespace App\Filament\Resources\Offers;

use App\Filament\Forms\Components\JsonTextarea;
use App\Filament\Resources\Concerns\ProtectsReferencedRecords;
use App\Filament\Resources\Offers\Pages\CreateOffer;
use App\Filament\Resources\Offers\Pages\EditOffer;
use App\Filament\Resources\Offers\Pages\ListOffers;
use App\Models\Offer;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OfferResource extends Resource
{
    use ProtectsReferencedRecords;

    protected static ?int $navigationSort = 3;

    protected static function deletionBlockingRelationships(): array
    {
        return ['landings', 'leads'];
    }

    protected static ?string $model = Offer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('vertical_id')
                    ->relationship('vertical', 'name')
                    ->searchable()->preload()
                    ->disabled(fn (?Offer $record): bool => $record !== null && $record->landings()->exists())
                    ->required(),
                Select::make('affiliate_network_id')
                    ->relationship('affiliateNetwork', 'name')
                    ->searchable()->preload()->required(),
                TextInput::make('name')
                    ->required()->maxLength(255),
                TextInput::make('product_name')
                    ->required()->maxLength(255),
                TextInput::make('geo')
                    ->required()->length(2)->regex('/^[A-Z]{2}$/')->helperText('ISO country code, for example SI.'),
                TextInput::make('language')
                    ->required()->maxLength(10)->default('sl'),
                TextInput::make('currency')
                    ->required()->length(3)->regex('/^[A-Z]{3}$/')->default('EUR'),
                TextInput::make('price_old')
                    ->required()
                    ->numeric()->minValue(0)->maxValue(9999999999.99)->step('0.01')->rules(['decimal:0,2'])
                    ->default(0),
                TextInput::make('price_new')
                    ->required()
                    ->numeric()->minValue(0)->maxValue(9999999999.99)->step('0.01')->rules(['decimal:0,2'])
                    ->default(0),
                JsonTextarea::make('network_config')
                    ->columnSpanFull(),
                Textarea::make('head_scripts')
                    ->columnSpanFull(),
                Textarea::make('body_scripts')
                    ->columnSpanFull(),
                Textarea::make('thanks_scripts')
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('vertical.name')
                    ->searchable(),
                TextColumn::make('affiliateNetwork.name')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('product_name')
                    ->searchable(),
                TextColumn::make('geo')
                    ->searchable(),
                TextColumn::make('language')
                    ->searchable(),
                TextColumn::make('currency')
                    ->searchable(),
                TextColumn::make('price_old')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('price_new')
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
            ->filters([
                //
            ])
            ->recordActions([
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
            'index' => ListOffers::route('/'),
            'create' => CreateOffer::route('/create'),
            'edit' => EditOffer::route('/{record}/edit'),
        ];
    }
}
