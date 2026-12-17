<?php

namespace App\Filament\Resources\McdmCriterionResource\Pages;

use App\Filament\Resources\McdmCriterionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMcdmCriteria extends ListRecords
{
    protected static string $resource = McdmCriterionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
