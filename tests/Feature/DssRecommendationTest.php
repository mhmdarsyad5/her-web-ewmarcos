<?php

use App\Models\Product;

test('dss recommend validates required weight and height', function () {
    $response = $this->postJson(route('dss.recommend'), []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['berat', 'tinggi']);
});

test('dss recommend excludes diesel forklifts for indoor clean environments', function () {
    Product::create([
        'name_id' => 'Forklift Diesel 3 Ton',
        'slug' => 'forklift-diesel-3-ton',
        'is_active' => true,
        'energy_type' => 'Diesel',
        'operating_environment' => 'outdoor',
        'load_capacity_max' => 3000,
        'lift_height_max' => 4500,
        'service_weight_min' => 4200,
        'turning_radius_min' => 2400,
        'price' => 300000000,
    ]);

    Product::create([
        'name_id' => 'Forklift Electric 3 Ton',
        'slug' => 'forklift-electric-3-ton',
        'is_active' => true,
        'energy_type' => 'Electric',
        'operating_environment' => 'indoor',
        'load_capacity_max' => 3000,
        'lift_height_max' => 4500,
        'service_weight_min' => 3800,
        'turning_radius_min' => 2100,
        'price' => 350000000,
    ]);

    $response = $this->postJson(route('dss.recommend'), [
        'work_environment' => 'indoor_clean',
        'material_type' => 'food_pharma',
        'berat' => 2000,
        'tinggi' => 3.0,
    ]);

    $response->assertSuccessful();

    $data = $response->json();
    $names = collect($data['results'] ?? [])->pluck('name')->all();

    expect($names)->toContain('Forklift Electric 3 Ton')
        ->and($names)->not->toContain('Forklift Diesel 3 Ton');

    $this->assertDatabaseCount('recommendation_logs', 1);
});
