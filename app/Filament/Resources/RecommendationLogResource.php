<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RecommendationLogResource\Pages;
use App\Filament\Resources\RecommendationLogs\Tables\RecommendationLogTable;
use App\Models\Product;
use App\Models\RecommendationLog;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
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

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan Rekomendasi')
                ->columns(3)
                ->schema([
                    TextEntry::make('created_at')
                        ->label('Waktu Rekomendasi')
                        ->dateTime('d M Y H:i:s'),

                    TextEntry::make('product.name_id')
                        ->label('Rekomendasi Utama (Rank 1)')
                        ->weight('bold'),

                    TextEntry::make('trace.fallback_applied')
                        ->label('Status Penyaringan')
                        ->badge()
                        ->color(fn ($state) => $state ? 'warning' : 'success')
                        ->formatStateUsing(fn ($state) => $state ? 'Fallback (Tidak Ada Unit Match)' : 'Normal (Lolos Hard Filtering)'),
                ]),

            Section::make('Parameter Masukan Pengguna')
                ->columns(3)
                ->schema([
                    TextEntry::make('input_parameters.work_environment')
                        ->label('Lingkungan Kerja')
                        ->formatStateUsing(fn ($state) => $state ?: '-'),

                    TextEntry::make('input_parameters.material_type')
                        ->label('Jenis Material')
                        ->formatStateUsing(fn ($state) => $state ?: '-'),

                    TextEntry::make('input_parameters.city')
                        ->label('Kota Operasional')
                        ->formatStateUsing(fn ($state) => $state ?: '-'),

                    TextEntry::make('input_parameters.weight')
                        ->label('Beban Muatan')
                        ->formatStateUsing(fn ($state) => $state ? number_format((float) $state, 0, ',', '.').' kg' : '-'),

                    TextEntry::make('input_parameters.height')
                        ->label('Tinggi Angkat')
                        ->formatStateUsing(fn ($state) => $state !== null && $state !== '' ? $state.' m' : '-'),

                    TextEntry::make('input_parameters.aisle_width')
                        ->label('Lebar Lorong')
                        ->formatStateUsing(fn ($state) => $state ? $state.' m' : '-'),

                    TextEntry::make('input_parameters.ramp_condition')
                        ->label('Kondisi Lantai')
                        ->formatStateUsing(fn ($state) => $state ?: '-'),
                ]),

            Section::make('Jejak Bobot Global EWM & Skor MARCOS')
                ->schema([
                    TextEntry::make('weights_summary')
                        ->label('Bobot Kriteria Global EWM')
                        ->state(function (RecommendationLog $record): string {
                            $weights = $record->weights;
                            if (! is_array($weights) || empty($weights)) {
                                return '-';
                            }

                            return collect($weights)
                                ->map(fn ($w, $code) => $code.': '.number_format(((float) $w) * 100, 2, ',', '.').'%')
                                ->implode('  |  ');
                        }),

                    TextEntry::make('scores_summary')
                        ->label('Peringkat Skor MARCOS (Top 5)')
                        ->state(function (RecommendationLog $record): string {
                            $scores = $record->scores;
                            if (! is_array($scores) || empty($scores)) {
                                return '-';
                            }

                            $top = array_slice($scores, 0, 5, true);
                            $productNames = Product::whereIn('id', array_keys($top))->pluck('name_id', 'id');

                            $lines = [];
                            $rank = 1;
                            foreach ($top as $productId => $score) {
                                $name = $productNames[$productId] ?? "Unit #{$productId}";
                                $lines[] = "#{$rank} {$name} (Skor: ".number_format((float) $score, 6, ',', '.').')';
                                $rank++;
                            }

                            return implode("\n", $lines);
                        })
                        ->extraAttributes(['class' => 'whitespace-pre-line']),
                ]),
        ]);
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
