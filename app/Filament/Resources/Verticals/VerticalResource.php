<?php

namespace App\Filament\Resources\Verticals;

use App\Filament\Resources\Concerns\ProtectsReferencedRecords;
use App\Filament\Resources\Verticals\Pages\CreateVertical;
use App\Filament\Resources\Verticals\Pages\EditVertical;
use App\Filament\Resources\Verticals\Pages\ListVerticals;
use App\Models\Vertical;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VerticalResource extends Resource
{
    use ProtectsReferencedRecords;

    protected static ?int $navigationSort = 1;

    protected static function deletionBlockingRelationships(): array
    {
        return ['offers', 'stories', 'components'];
    }

    protected static ?string $model = Vertical::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()->maxLength(255),
                TextInput::make('slug')
                    ->required()->maxLength(255)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true),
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
                TextColumn::make('slug')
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
            'index' => ListVerticals::route('/'),
            'create' => CreateVertical::route('/create'),
            'edit' => EditVertical::route('/{record}/edit'),
        ];
    }
}
