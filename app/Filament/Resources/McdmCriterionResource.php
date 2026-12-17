<?php

namespace App\Filament\Resources;

use App\Filament\Resources\McdmCriteria\Schemas\McdmCriterionForm;
use App\Filament\Resources\McdmCriteria\Tables\McdmCriterionTable;
use App\Filament\Resources\McdmCriterionResource\Pages;
use App\Models\McdmCriterion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class McdmCriterionResource extends Resource
{
    protected static ?string $model = McdmCriterion::class;

    protected static ?string $label = 'Kriteria MCDM';

    protected static ?string $pluralLabel = 'Kriteria MCDM (EWM - MARCOS)';

    protected static UnitEnum|string|null $navigationGroup = 'Sistem Rekomendasi (DSS)';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return McdmCriterionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return McdmCriterionTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMcdmCriteria::route('/'),
            'create' => Pages\CreateMcdmCriterion::route('/create'),
            'edit' => Pages\EditMcdmCriterion::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }
}
