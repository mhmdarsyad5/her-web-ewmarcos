<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RecommendationLogResource\Pages;
use App\Filament\Resources\RecommendationLogs\Tables\RecommendationLogTable;
use App\Models\RecommendationLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

class RecommendationLogResource extends Resource
{
    protected static ?string $model = RecommendationLog::class;

    protected static ?string $label = 'Log Rekomendasi';

    protected static ?string $pluralLabel = 'Riwayat Rekomendasi DSS';

    protected static UnitEnum|string|null $navigationGroup = 'Sistem Rekomendasi (DSS)';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return RecommendationLogTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRecommendationLogs::route('/'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }
}
