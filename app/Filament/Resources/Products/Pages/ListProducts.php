<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\CsvImportService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importCsv')
                ->label('Import CSV Produk')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('success')
                ->form([
                    FileUpload::make('csv_file')
                        ->label('File CSV Hangcha / Produk')
                        ->helperText('Pilih file CSV spesifikasi produk (pemisah kolom titik koma ";").')
                        ->disk('local')
                        ->directory('temp_csv_imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'csv'])
                        ->required(),
                ])
                ->action(function (array $data, CsvImportService $importer) {
                    $filePath = Storage::disk('local')->path($data['csv_file']);
                    try {
                        $count = $importer->import($filePath);
                        Notification::make()
                            ->title('Import Produk Berhasil')
                            ->body("Sukses mengimpor {$count} produk ke dalam katalog.")
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Import Gagal')
                            ->body('Terjadi kesalahan: '.$e->getMessage())
                            ->danger()
                            ->send();
                    } finally {
                        if (Storage::disk('local')->exists($data['csv_file'])) {
                            Storage::disk('local')->delete($data['csv_file']);
                        }
                    }
                }),

            CreateAction::make(),
        ];
    }
}
