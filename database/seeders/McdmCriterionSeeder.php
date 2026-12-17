<?php

namespace Database\Seeders;

use App\Models\McdmCriterion;
use Illuminate\Database\Seeder;

/**
 * Seed the MCDM criteria used for the recommendation system.
 */
class McdmCriterionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $criteria = [
            ['code' => 'LC', 'name' => 'Load Capacity', 'type' => 'benefit', 'sort_order' => 1],
            ['code' => 'LH', 'name' => 'Lift Height', 'type' => 'benefit', 'sort_order' => 2],
            ['code' => 'SW', 'name' => 'Service Weight', 'type' => 'cost', 'sort_order' => 3],
            ['code' => 'FP', 'name' => 'Footprint (L×W×H)', 'type' => 'cost', 'sort_order' => 4],
            ['code' => 'TR', 'name' => 'Turning Radius', 'type' => 'cost', 'sort_order' => 5],
            ['code' => 'OT', 'name' => 'Operator Type', 'type' => 'benefit', 'sort_order' => 6],
            ['code' => 'GD', 'name' => 'Gradeability', 'type' => 'benefit', 'sort_order' => 7],
            ['code' => 'TS', 'name' => 'Travel Speed', 'type' => 'benefit', 'sort_order' => 8],
            ['code' => 'BV', 'name' => 'Battery Voltage', 'type' => 'benefit', 'sort_order' => 9],
            ['code' => 'BC', 'name' => 'Battery Capacity (Ah)', 'type' => 'benefit', 'sort_order' => 10],
        ];

        foreach ($criteria as $data) {
            McdmCriterion::updateOrCreate(
                ['code' => $data['code']],
                $data
            );
        }
    }
}
