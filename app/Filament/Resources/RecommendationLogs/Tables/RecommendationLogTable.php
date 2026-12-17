<?php

namespace App\Filament\Resources\RecommendationLogs\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RecommendationLogTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu Rekomendasi')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),

                TextColumn::make('product.name_id')
                    ->label('Rekomendasi Utama (Rank 1)')
                    ->searchable()
                    ->weight('bold'),

                TextColumn::make('input_parameters.weight')
                    ->label('Beban (kg)')
                    ->formatStateUsing(fn ($state) => $state ? $state.' kg' : '-'),

                TextColumn::make('input_parameters.height')
                    ->label('Tinggi (m)')
                    ->formatStateUsing(fn ($state) => $state ? $state.' m' : '-'),

                TextColumn::make('input_parameters.aisle_width')
                    ->label('Lebar Lorong')
                    ->formatStateUsing(fn ($state) => $state ? $state.' m' : '-'),

                TextColumn::make('input_parameters.floor_grade')
                    ->label('Kemiringan')
                    ->formatStateUsing(fn ($state) => $state ? $state.'%' : '-'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
