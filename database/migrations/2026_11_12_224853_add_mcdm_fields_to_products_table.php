<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('category')->nullable()->after('product_type');

            // Load Capacity (kg)
            $table->double('load_capacity_min')->nullable();
            $table->double('load_capacity_max')->nullable();

            // Lift Height (mm)
            $table->double('lift_height_min')->nullable();
            $table->double('lift_height_max')->nullable();

            // Service Weight (kg)
            $table->double('service_weight_min')->nullable();
            $table->double('service_weight_max')->nullable();

            // Dimensions (L×W×H) in mm
            $table->double('dimension_length_min')->nullable();
            $table->double('dimension_length_max')->nullable();
            $table->double('dimension_width_min')->nullable();
            $table->double('dimension_width_max')->nullable();
            $table->double('dimension_height_min')->nullable();
            $table->double('dimension_height_max')->nullable();

            // Footprint volume (m3) L * W * H / 1e9
            $table->double('footprint_min')->nullable();
            $table->double('footprint_max')->nullable();

            // Turning Radius (mm)
            $table->double('turning_radius_min')->nullable();
            $table->double('turning_radius_max')->nullable();

            // Gradeability (%)
            $table->double('gradeability_min')->nullable();
            $table->double('gradeability_max')->nullable();

            // Travel Speed (km/h)
            $table->double('travel_speed_min')->nullable();
            $table->double('travel_speed_max')->nullable();

            // Battery Voltage (V)
            $table->double('battery_voltage_min')->nullable();
            $table->double('battery_voltage_max')->nullable();

            // Battery Capacity (Ah)
            $table->double('battery_capacity_min')->nullable();
            $table->double('battery_capacity_max')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'category',
                'load_capacity_min', 'load_capacity_max',
                'lift_height_min', 'lift_height_max',
                'service_weight_min', 'service_weight_max',
                'dimension_length_min', 'dimension_length_max',
                'dimension_width_min', 'dimension_width_max',
                'dimension_height_min', 'dimension_height_max',
                'footprint_min', 'footprint_max',
                'turning_radius_min', 'turning_radius_max',
                'gradeability_min', 'gradeability_max',
                'travel_speed_min', 'travel_speed_max',
                'battery_voltage_min', 'battery_voltage_max',
                'battery_capacity_min', 'battery_capacity_max',
            ]);
        });
    }
};
