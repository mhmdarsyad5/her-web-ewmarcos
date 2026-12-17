<?php

use App\Models\McdmCriterion;
use App\Services\Mcdm\EntropyWeightService;
use App\Services\Mcdm\MarcosService;
use App\Services\RecommendationService;

test('entropy weight service calculates normalized weights summing to one', function () {
    $criteria = collect([
        new McdmCriterion(['code' => 'LC', 'name' => 'Load Capacity', 'type' => 'benefit']),
        new McdmCriterion(['code' => 'SW', 'name' => 'Service Weight', 'type' => 'cost']),
    ]);

    $alternatives = [
        ['LC' => 1500, 'SW' => 2500],
        ['LC' => 3000, 'SW' => 4200],
        ['LC' => 5000, 'SW' => 6800],
    ];

    $result = (new EntropyWeightService)->calculate($alternatives, $criteria);

    expect($result['weights'])->toHaveKeys(['LC', 'SW']);
    $sum = array_sum($result['weights']);
    expect($sum)->toBeGreaterThan(0.999)->and($sum)->toBeLessThan(1.001);
});

test('entropy weight service respects manual override weights', function () {
    $criteria = collect([
        new McdmCriterion(['code' => 'LC', 'name' => 'Load Capacity', 'type' => 'benefit', 'override_weight' => 0.6]),
        new McdmCriterion(['code' => 'SW', 'name' => 'Service Weight', 'type' => 'cost']),
    ]);

    $alternatives = [
        ['LC' => 1500, 'SW' => 2500],
        ['LC' => 3000, 'SW' => 4200],
    ];

    $result = (new EntropyWeightService)->calculate($alternatives, $criteria);

    expect($result['weights']['LC'])->toBe(0.6)
        ->and(round($result['weights']['SW'], 4))->toBe(0.4);
});

test('marcos service ranks dominant alternative first and handles empty input', function () {
    $criteria = collect([
        new McdmCriterion(['code' => 'LC', 'name' => 'Load Capacity', 'type' => 'benefit']),
        new McdmCriterion(['code' => 'SW', 'name' => 'Service Weight', 'type' => 'cost']),
    ]);

    $weights = ['LC' => 0.5, 'SW' => 0.5];
    $marcos = new MarcosService;

    expect($marcos->score([], $criteria, $weights)['rankings'])->toBe([]);

    $alternatives = [
        ['id' => 1, 'name' => 'Weak Heavy', 'LC' => 1500, 'SW' => 5000],
        ['id' => 2, 'name' => 'Strong Light', 'LC' => 3000, 'SW' => 2500],
    ];

    $scored = $marcos->score($alternatives, $criteria, $weights);

    expect($scored['rankings'])->toHaveCount(2)
        ->and($scored['rankings'][0]['id'])->toBe(2)
        ->and($scored['rankings'][0]['rank'])->toBe(1)
        ->and($scored['rankings'][1]['rank'])->toBe(2);
});

test('recommendation service applies residual capacity derating above 3.3m', function () {
    $service = new RecommendationService(new EntropyWeightService, new MarcosService);

    expect($service->getResidualCapacityFactor(3.0))->toBe(1.0)
        ->and($service->getResidualCapacityFactor(3.3))->toBe(1.0)
        ->and(round($service->getResidualCapacityFactor(5.3), 2))->toBe(0.8)
        ->and($service->getResidualCapacityFactor(12.0))->toBe(0.4)
        ->and(round($service->calculateRequiredNominalCapacity(2000, 5.3), 2))->toBe(2500.0);
});
