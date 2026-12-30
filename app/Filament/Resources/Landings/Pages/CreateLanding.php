<?php

namespace App\Filament\Resources\Landings\Pages;

use App\Filament\Resources\Landings\LandingResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLanding extends CreateRecord
{
    protected static string $resource = LandingResource::class;

    public function mount(): void
    {
        parent::mount();

        $this->data['components_map'] = LandingResource::emptyComponentMap();
    }
}
