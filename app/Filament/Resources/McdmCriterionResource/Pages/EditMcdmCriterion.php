<?php

namespace App\Filament\Resources\McdmCriterionResource\Pages;

use App\Filament\Resources\McdmCriterionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMcdmCriterion extends EditRecord
{
    protected static string $resource = McdmCriterionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
