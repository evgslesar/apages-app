<?php

namespace App\Filament\Resources\Landings\Pages;

use App\Filament\Resources\Landings\LandingResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLanding extends EditRecord
{
    protected static string $resource = LandingResource::class;

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['components_map'] = array_merge(
            LandingResource::emptyComponentMap(),
            is_array($data['components_map'] ?? null) ? $data['components_map'] : [],
        );

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
