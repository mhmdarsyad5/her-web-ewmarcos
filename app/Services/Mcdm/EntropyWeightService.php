<?php

namespace App\Services\Mcdm;

use Illuminate\Support\Collection;

/**
 * Service to calculate criteria weights using the Entropy Weight Method (EWM).
 * Objective weighting method based on data variability/dispersion.
 */
class EntropyWeightService
{
    /**
     * Calculate objective weights using Entropy Weight Method.
     *
     * @param  array  $alternatives  Array of alternatives with criteria key => numeric value
     * @param  Collection  $criteria  Collection of McdmCriterion models
     * @return array [
     *               'weights' => [criterion_code => float],
     *               'entropy' => [criterion_code => float],
     *               'diversity' => [criterion_code => float],
     *               'matrix_normalized' => [...]
     *               ]
     */
    public function calculate(array $alternatives, Collection $criteria): array
    {
        $m = count($alternatives); // number of alternatives
        if ($m <= 1) {
            // If 1 or 0 alternatives, return equal weights or overrides
            $defaultWeight = $criteria->count() > 0 ? 1.0 / $criteria->count() : 0;
            $res = [];
            foreach ($criteria as $c) {
                $res[$c->code] = $c->override_weight ?? $defaultWeight;
            }

            return [
                'weights' => $res,
                'entropy' => [],
                'diversity' => [],
                'matrix_normalized' => [],
            ];
        }

        // 1. Calculate sum per criterion for normalization (p_ij = x_ij / sum(x_j))
        $sums = [];
        foreach ($criteria as $criterion) {
            $code = $criterion->code;
            $sums[$code] = 0;
            foreach ($alternatives as $alt) {
                $sums[$code] += (float) ($alt[$code] ?? 0.0001);
            }
            // avoid zero sum
            if ($sums[$code] == 0) {
                $sums[$code] = 0.0001;
            }
        }

        // 2. Normalization matrix P_ij
        $pMatrix = [];
        foreach ($alternatives as $i => $alt) {
            foreach ($criteria as $criterion) {
                $code = $criterion->code;
                $val = (float) ($alt[$code] ?? 0.0001);
                $pMatrix[$i][$code] = $val / $sums[$code];
            }
        }

        // 3. Calculate Entropy E_j = -k * sum(p_ij * ln(p_ij)) where k = 1 / ln(m)
        $k = 1.0 / log($m);
        $entropy = [];
        $diversity = [];
        $totalDiversity = 0;

        foreach ($criteria as $criterion) {
            $code = $criterion->code;

            // If admin configured manual override_weight, we record it
            if ($criterion->override_weight !== null) {
                continue;
            }

            $sumPInP = 0;
            foreach ($alternatives as $i => $alt) {
                $p = $pMatrix[$i][$code];
                if ($p > 0) {
                    $sumPInP += $p * log($p);
                }
            }

            $e_j = -$k * $sumPInP;

            // Constrain e_j to [0, 1] for numerical stability
            $e_j = max(0.0, min(1.0, $e_j));

            $entropy[$code] = round($e_j, 6);
            $d_j = 1.0 - $e_j; // degree of diversification
            $diversity[$code] = round($d_j, 6);
            $totalDiversity += $d_j;
        }

        // 4. Calculate Weights W_j = d_j / sum(d_j)
        $weights = [];
        $overriddenTotal = 0;
        $overriddenCount = 0;

        foreach ($criteria as $criterion) {
            if ($criterion->override_weight !== null) {
                $weights[$criterion->code] = (float) $criterion->override_weight;
                $overriddenTotal += (float) $criterion->override_weight;
                $overriddenCount++;
            }
        }

        $remainingWeight = max(0, 1.0 - $overriddenTotal);

        foreach ($criteria as $criterion) {
            $code = $criterion->code;
            if ($criterion->override_weight !== null) {
                continue;
            }

            if ($totalDiversity > 0) {
                $weights[$code] = round(($diversity[$code] / $totalDiversity) * $remainingWeight, 6);
            } else {
                $count = $criteria->count() - $overriddenCount;
                $weights[$code] = $count > 0 ? round($remainingWeight / $count, 6) : 0;
            }
        }

        return [
            'weights' => $weights,
            'entropy' => $entropy,
            'diversity' => $diversity,
            'matrix_normalized' => $pMatrix,
        ];
    }
}
