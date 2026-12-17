<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Str;

class CsvImportService
{
    /**
     * Import products from CSV file.
     *
     * @return int Count of imported products
     */
    public function import(string $csvPath): int
    {
        if (! file_exists($csvPath)) {
            throw new \RuntimeException("CSV file not found: {$csvPath}");
        }

        $file = fopen($csvPath, 'r');
        $headers = fgetcsv($file, 0, ';');

        $imported = 0;

        while (($row = fgetcsv($file, 0, ';')) !== false) {
            if (empty($row) || ! isset($row[0]) || trim($row[0]) === '') {
                continue;
            }

            $name = trim($row[0]);
            $productType = isset($row[1]) ? trim($row[1]) : null;
            $category = isset($row[2]) ? trim($row[2]) : null;
            $loadCapRaw = isset($row[3]) ? trim($row[3]) : null;
            $liftHeightRaw = isset($row[4]) ? trim($row[4]) : null;
            $serviceWeightRaw = isset($row[5]) ? trim($row[5]) : null;
            $dimensionsRaw = isset($row[6]) ? trim($row[6]) : null;
            $turningRadiusRaw = isset($row[7]) ? trim($row[7]) : null;
            $operatorTypeRaw = isset($row[8]) ? trim($row[8]) : null;
            $gradeabilityRaw = isset($row[9]) ? trim($row[9]) : null;
            $travelSpeedRaw = isset($row[10]) ? trim($row[10]) : null;
            $batteryVoltageRaw = isset($row[11]) ? trim($row[11]) : null;

            // Parse numbers and ranges
            $loadCap = $this->parseRange($loadCapRaw);
            $liftHeight = $this->parseRange($liftHeightRaw);
            $serviceWeight = $this->parseRange($serviceWeightRaw);
            $turningRadius = $this->parseRange($turningRadiusRaw);
            $gradeability = $this->parseRange($gradeabilityRaw);
            $travelSpeed = $this->parseRange($travelSpeedRaw);

            // Parse dimensions L*W*H
            $dims = $this->parseDimensions($dimensionsRaw);

            // Parse battery voltage and capacity
            $battery = $this->parseBattery($batteryVoltageRaw);

            // Base slug
            $baseSlug = Str::slug($name);
            $slug = $baseSlug;
            $counter = 1;
            while (Product::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$counter}";
                $counter++;
            }

            // Map product type to registered ProductType slugs (electric, diesel, pallet-truck, pallet-stacker, warehouse, reach-truck)
            $productTypeSlug = $this->mapProductTypeSlug($name, $productType, $category);

            // Determine operator type clean string
            $operatorType = null;
            if ($operatorTypeRaw) {
                if (stripos($operatorTypeRaw, 'pedestrian') !== false && stripos($operatorTypeRaw, 'standing') !== false) {
                    $operatorType = 'Standing/Pedestrian';
                } elseif (stripos($operatorTypeRaw, 'seated') !== false) {
                    $operatorType = 'Seated';
                } elseif (stripos($operatorTypeRaw, 'standing') !== false) {
                    $operatorType = 'Standing';
                } elseif (stripos($operatorTypeRaw, 'pedestrian') !== false) {
                    $operatorType = 'Pedestrian';
                } else {
                    $operatorType = trim($operatorTypeRaw);
                }
            }

            // Energy type
            $energyType = 'Electric';
            if ($category && stripos($category, 'lithium') !== false) {
                $energyType = 'Lithium-Ion';
            } elseif ($category && stripos($category, 'diesel') !== false) {
                $energyType = 'Diesel';
            } elseif ($category && stripos($category, 'lpg') !== false) {
                $energyType = 'LPG/Gasoline';
            }

            // Determine operating environment
            $operatingEnv = 'both';
            $lowerName = strtolower($name);
            $lowerCat = strtolower($category ?? '');
            $lowerType = strtolower($productType ?? '');

            if (str_contains($lowerName, 'rough terrain') || str_contains($lowerName, 'empty container') || str_contains($lowerName, 'reach stacker')) {
                $operatingEnv = 'outdoor';
            } elseif ($energyType === 'Diesel' || str_contains($lowerCat, 'diesel') || str_contains($lowerType, 'diesel')) {
                $operatingEnv = 'outdoor';
            } elseif (
                str_contains($lowerName, 'pallet truck') ||
                str_contains($lowerName, 'pallet stacker') ||
                str_contains($lowerName, 'reach truck') ||
                str_contains($lowerName, 'order picker') ||
                str_contains($lowerName, 'vna') ||
                str_contains($lowerName, 'very narrow aisle')
            ) {
                $operatingEnv = 'indoor';
            } else {
                $operatingEnv = 'both';
            }

            Product::create([
                'name_id' => $name,
                'slug' => $slug,
                'product_type' => $productTypeSlug,
                'category' => $category,
                'energy_type' => $energyType,
                'operating_environment' => $operatingEnv,
                'operator_type' => $operatorType,
                'tagline' => "Hangcha {$name}",
                'description_id' => "Spesifikasi resmi {$name} untuk kebutuhan material handling pergudangan.",
                'is_active' => true,
                'price' => 0,

                // Raw strings for display
                'load_capacity' => $loadCapRaw,
                'lift_height' => $liftHeightRaw,

                // Normalized numeric min/max
                'load_capacity_min' => $loadCap['min'],
                'load_capacity_max' => $loadCap['max'],
                'min_capacity_kg' => $loadCap['min'] ? (int) $loadCap['min'] : null,
                'max_capacity_kg' => $loadCap['max'] ? (int) $loadCap['max'] : null,

                'lift_height_min' => $liftHeight['min'],
                'lift_height_max' => $liftHeight['max'],
                'max_lift_height_mm' => $liftHeight['max'] ? (int) $liftHeight['max'] : null,

                'service_weight_min' => $serviceWeight['min'],
                'service_weight_max' => $serviceWeight['max'],

                'dimension_length_min' => $dims['length_min'],
                'dimension_length_max' => $dims['length_max'],
                'dimension_width_min' => $dims['width_min'],
                'dimension_width_max' => $dims['width_max'],
                'dimension_height_min' => $dims['height_min'],
                'dimension_height_max' => $dims['height_max'],
                'footprint_min' => $dims['footprint_min'],
                'footprint_max' => $dims['footprint_max'],

                'turning_radius_min' => $turningRadius['min'],
                'turning_radius_max' => $turningRadius['max'],

                'gradeability_min' => $gradeability['min'],
                'gradeability_max' => $gradeability['max'],

                'travel_speed_min' => $travelSpeed['min'],
                'travel_speed_max' => $travelSpeed['max'],

                'battery_voltage_min' => $battery['voltage_min'],
                'battery_voltage_max' => $battery['voltage_max'],
                'battery_capacity_min' => $battery['capacity_min'],
                'battery_capacity_max' => $battery['capacity_max'],

                'specifications' => [
                    ['key' => 'Tipe Produk', 'value' => $productType ?? '-'],
                    ['key' => 'Kategori Tenaga', 'value' => $category ?? '-'],
                    ['key' => 'Kapasitas Beban', 'value' => $loadCapRaw ?? '-'],
                    ['key' => 'Tinggi Angkat', 'value' => $liftHeightRaw ?? '-'],
                    ['key' => 'Service Weight (Bobot Unit)', 'value' => $serviceWeightRaw ?? '-'],
                    ['key' => 'Dimensi Unit (P x L x T)', 'value' => $dimensionsRaw ?? '-'],
                    ['key' => 'Radius Putar (Turning Radius)', 'value' => $turningRadiusRaw ?? '-'],
                    ['key' => 'Tipe Operator', 'value' => $operatorTypeRaw ?? '-'],
                    ['key' => 'Kemampuan Tanjakan (Gradeability)', 'value' => $gradeabilityRaw ?? '-'],
                    ['key' => 'Kecepatan Tempuh (Travel Speed)', 'value' => $travelSpeedRaw ?? '-'],
                    ['key' => 'Spesifikasi Baterai / Voltase', 'value' => $batteryVoltageRaw ?? '-'],
                ],
            ]);

            $imported++;
        }

        fclose($file);

        return $imported;
    }

    /**
     * Parse range like "4,000~5,000kg" or "1.500~2.000kg" or "1200mm" or "17%"
     */
    public function parseRange(?string $raw): array
    {
        if (! $raw || trim($raw) === '/' || trim($raw) === '') {
            return ['min' => null, 'max' => null];
        }

        // Clean units, spaces, and normalize dots/commas
        $clean = str_ireplace(['kg', 'mm', 'km/h', '%', 'm', ' '], '', $raw);

        // Split by range symbols
        $parts = preg_split('/[~–\-]/', $clean);

        if (count($parts) >= 2) {
            $minVal = $this->cleanNumeric($parts[0]);
            $maxVal = $this->cleanNumeric($parts[1]);

            return [
                'min' => $minVal,
                'max' => $maxVal ?? $minVal,
            ];
        }

        $val = $this->cleanNumeric($parts[0]);

        return ['min' => $val, 'max' => $val];
    }

    /**
     * Clean numeric value handling thousands separators (dot or comma)
     */
    protected function cleanNumeric(?string $val): ?float
    {
        if ($val === null || trim($val) === '' || trim($val) === '/') {
            return null;
        }

        $val = trim($val);

        // If string contains both comma and dot (e.g. 1,234.56 or 1.234,56)
        if (str_contains($val, '.') && str_contains($val, ',')) {
            // standard US
            $val = str_replace(',', '', $val);
        } else {
            // If dot is used as thousands separator, e.g. "4.000"
            if (preg_match('/^\d{1,3}\.\d{3}$/', $val)) {
                $val = str_replace('.', '', $val);
            }
            // If comma is used as thousands separator, e.g. "4,000"
            if (preg_match('/^\d{1,3}\,\d{3}$/', $val)) {
                $val = str_replace(',', '', $val);
            }
            // If comma is decimal separator e.g. "16,5"
            $val = str_replace(',', '.', $val);
        }

        // Extract float
        preg_match('/[-+]?[0-9]*\.?[0-9]+/', $val, $matches);
        if (! empty($matches)) {
            return (float) $matches[0];
        }

        return null;
    }

    /**
     * Parse dimensions like "4120~4300*1420~1490*2350mm"
     */
    public function parseDimensions(?string $raw): array
    {
        $default = [
            'length_min' => null, 'length_max' => null,
            'width_min' => null, 'width_max' => null,
            'height_min' => null, 'height_max' => null,
            'footprint_min' => null, 'footprint_max' => null,
        ];

        if (! $raw || trim($raw) === '/' || trim($raw) === '') {
            return $default;
        }

        $clean = str_ireplace(['mm', ' '], '', $raw);
        $parts = explode('*', $clean);

        if (count($parts) >= 2) {
            $lRange = $this->parseRange($parts[0]);
            $wRange = $this->parseRange($parts[1]);
            $hRange = isset($parts[2]) ? $this->parseRange($parts[2]) : ['min' => null, 'max' => null];

            $footprintMin = null;
            $footprintMax = null;

            if ($lRange['min'] && $wRange['min']) {
                $h = $hRange['min'] ?? 1000;
                $footprintMin = round(($lRange['min'] * $wRange['min'] * $h) / 1e9, 4);
            }
            if ($lRange['max'] && $wRange['max']) {
                $h = $hRange['max'] ?? ($hRange['min'] ?? 1000);
                $footprintMax = round(($lRange['max'] * $wRange['max'] * $h) / 1e9, 4);
            }

            return [
                'length_min' => $lRange['min'],
                'length_max' => $lRange['max'],
                'width_min' => $wRange['min'],
                'width_max' => $wRange['max'],
                'height_min' => $hRange['min'],
                'height_max' => $hRange['max'],
                'footprint_min' => $footprintMin,
                'footprint_max' => $footprintMax,
            ];
        }

        return $default;
    }

    /**
     * Parse battery like "80v/460Ah" or "48~80v/271~500Ah"
     */
    public function parseBattery(?string $raw): array
    {
        $default = [
            'voltage_min' => null, 'voltage_max' => null,
            'capacity_min' => null, 'capacity_max' => null,
        ];

        if (! $raw || trim($raw) === '/' || trim($raw) === '') {
            return $default;
        }

        $parts = explode('/', $raw);
        $vRange = ['min' => null, 'max' => null];
        $cRange = ['min' => null, 'max' => null];

        if (count($parts) >= 1) {
            $vClean = str_ireplace(['v', ' '], '', $parts[0]);
            $vRange = $this->parseRange($vClean);
        }

        if (count($parts) >= 2) {
            $cClean = str_ireplace(['ah', ' '], '', $parts[1]);
            $cRange = $this->parseRange($cClean);
        }

        return [
            'voltage_min' => $vRange['min'],
            'voltage_max' => $vRange['max'],
            'capacity_min' => $cRange['min'],
            'capacity_max' => $cRange['max'],
        ];
    }

    /**
     * Map CSV raw type / name into one of the registered ProductType slugs:
     * electric, diesel, pallet-truck, pallet-stacker, warehouse, reach-truck
     */
    protected function mapProductTypeSlug(string $name, ?string $rawType, ?string $rawCategory): string
    {
        $text = strtolower($name.' '.($rawType ?? '').' '.($rawCategory ?? ''));

        if (str_contains($text, 'pallet truck')) {
            return 'pallet-truck';
        }
        if (str_contains($text, 'pallet stacker') || str_contains($text, 'stacker')) {
            return 'pallet-stacker';
        }
        if (str_contains($text, 'reach truck')) {
            return 'reach-truck';
        }
        if (str_contains($text, 'diesel') || str_contains($text, 'internal combustion') || str_contains($text, 'ic forklift')) {
            return 'diesel';
        }
        if (str_contains($text, 'order picker') || str_contains($text, 'tow tractor') || str_contains($text, 'vna') || str_contains($text, 'storage assist') || str_contains($text, 'turret')) {
            return 'warehouse';
        }
        if (str_contains($text, 'rough terrain') || str_contains($text, 'container') || str_contains($text, 'reach stacker')) {
            return 'warehouse';
        }

        // Default for counterbalance forklift (XE, X, AE, A, XH series)
        return 'electric';
    }
}
