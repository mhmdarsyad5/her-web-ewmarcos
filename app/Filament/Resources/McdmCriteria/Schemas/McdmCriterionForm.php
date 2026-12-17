<?php

namespace App\Filament\Resources\McdmCriteria\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class McdmCriterionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Kode Kriteria')
                ->placeholder('Contoh: LC, LH, TR')
                ->required()
                ->unique(ignoreRecord: true),

            TextInput::make('name')
                ->label('Nama Kriteria')
                ->placeholder('Contoh: Load Capacity, Lift Height')
                ->required(),

            Select::make('type')
                ->label('Tipe Kriteria')
                ->options([
                    'benefit' => 'Benefit (Semakin tinggi semakin baik)',
                    'cost' => 'Cost (Semakin rendah semakin baik)',
                ])
                ->required(),

            TextInput::make('override_weight')
                ->label('Override Bobot Manual (Opsional)')
                ->helperText('Kosongkan jika ingin bobot dihitung otomatis oleh Entropy Weight Method (EWM)')
                ->numeric()
                ->minValue(0)
                ->maxValue(1)
                ->step(0.01),

            TextInput::make('sort_order')
                ->label('Urutan Tampil')
                ->numeric()
                ->default(0),

            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
        ]);
    }
}
