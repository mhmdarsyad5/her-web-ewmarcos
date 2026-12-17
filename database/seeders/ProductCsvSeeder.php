<?php

namespace Database\Seeders;

use App\Services\CsvImportService;
use Illuminate\Database\Seeder;

class ProductCsvSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $csvPath = database_path('seeders/HANGCHA_Product_DB_All_Product.csv');
        $importer = new CsvImportService;
        $count = $importer->import($csvPath);
        $this->command->info("Successfully imported {$count} products from CSV.");
    }
}
