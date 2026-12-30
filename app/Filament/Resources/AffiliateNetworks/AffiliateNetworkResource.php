<?php

namespace App\Filament\Resources\AffiliateNetworks;

use App\Filament\Forms\Components\JsonTextarea;
use App\Filament\Resources\AffiliateNetworks\Pages\CreateAffiliateNetwork;
use App\Filament\Resources\AffiliateNetworks\Pages\EditAffiliateNetwork;
use App\Filament\Resources\AffiliateNetworks\Pages\ListAffiliateNetworks;
use App\Filament\Resources\Concerns\ProtectsReferencedRecords;
use App\Models\AffiliateNetwork;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AffiliateNetworkResource extends Resource
{
    use ProtectsReferencedRecords;

    protected static ?int $navigationSort = 2;

    protected static function deletionBlockingRelationships(): array
    {
        return ['offers'];
    }

    protected static ?string $model = AffiliateNetwork::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()->maxLength(255),
                TextInput::make('driver')
                    ->required()->maxLength(255)->regex('/^[a-z][a-z0-9_]*$/')
                    ->default('webhook'),
                JsonTextarea::make('config')
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('driver')
                    ->searchable(),
                IconColumn::make('is_active')
                    ->boolean(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([TernaryFilter::make('is_active')])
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
            'index' => ListAffiliateNetworks::route('/'),
            'create' => CreateAffiliateNetwork::route('/create'),
            'edit' => EditAffiliateNetwork::route('/{record}/edit'),
        ];
    }
}
