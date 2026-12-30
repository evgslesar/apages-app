<?php

namespace App\Filament\Resources\Concerns;

use App\Models\Component;
use App\Models\Landing;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/** @phpstan-require-extends Resource */
trait ProtectsReferencedRecords
{
    /** @return list<string> */
    abstract protected static function deletionBlockingRelationships(): array;

    public static function canDelete(Model $record): bool
    {
        if (! parent::canDelete($record)) {
            return false;
        }

        foreach (static::deletionBlockingRelationships() as $relationship) {
            if ($record->{$relationship}()->exists()) {
                return false;
            }
        }

        if ($record instanceof Component) {
            foreach (array_keys(Component::MARKERS) as $marker) {
                if (Landing::query()->where('components_map->'.$marker, $record->getKey())->exists()) {
                    return false;
                }
            }
        }

        return true;
    }
}
