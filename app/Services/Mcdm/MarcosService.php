<?php

namespace App\Services\Mcdm;

use Illuminate\Support\Collection;

/**
 * Service to execute the MARCOS (Measurement of Alternatives and Ranking according to COmpromise Solution) method.
 */
class MarcosService
{
    /**
     * Calculate MARCOS ranking.
     *
     * @param  array  $alternatives  Array of alternatives with keys: id, name, and criteria codes
     * @param  Collection  $criteria  Collection of McdmCriterion
     * @param  array  $weights  Criteria weights [code => float]
     * @return array [
     *               'rankings' => [...],
     *               'trace' => [...]
     *               ]
     */
    public function score(array $alternatives, Collection $criteria, array $weights): array
    {
        $m = count($alternatives);
        if ($m === 0) {
            return ['rankings' => [], 'trace' => []];
        }

        // 1. Determine Ideal (AI) and Anti-Ideal (AAI) solutions
        $ideal = [];
        $antiIdeal = [];

        foreach ($criteria as $c) {
            $code = $c->code;
            $type = $c->type; // 'benefit' or 'cost'

            $values = array_map(function ($alt) use ($code) {
                return (float) ($alt[$code] ?? 0.0);
            }, $alternatives);

            $maxVal = max($values);
            $minVal = min($values);

            // Avoid absolute 0 for division stability
            if ($minVal == 0) {
                $minVal = 0.0001;
            }
            if ($maxVal == 0) {
                $maxVal = 0.0001;
            }

            if ($type === 'benefit') {
                $ideal[$code] = $maxVal;
                $antiIdeal[$code] = $minVal;
            } else {
                // Cost criterion: ideal is min, anti-ideal is max
                $ideal[$code] = $minVal;
                $antiIdeal[$code] = $maxVal;
            }
        }

        // 2. Extended Initial Matrix Normalization: n_ij
        // Benefit:
        // n_ij = x_ij / x_ai (where x_ai is ideal)
        // Cost:
        // n_ij = x_aai / x_ij (where x_aai is anti-ideal)
        $normMatrix = [];
        $normAAI = [];
        $normAI = [];

        foreach ($criteria as $c) {
            $code = $c->code;
            $type = $c->type;

            // Normalize Anti-Ideal row (AAI)
            if ($type === 'benefit') {
                $normAAI[$code] = $antiIdeal[$code] / $ideal[$code];
                $normAI[$code] = $ideal[$code] / $ideal[$code]; // 1.0
            } else {
                $normAAI[$code] = $antiIdeal[$code] / $antiIdeal[$code]; // 1.0
                $normAI[$code] = $antiIdeal[$code] / $ideal[$code];
            }

            // Normalize each alternative
            foreach ($alternatives as $i => $alt) {
                $x = (float) ($alt[$code] ?? 0.0001);
                if ($x <= 0) {
                    $x = 0.0001;
                }

                if ($type === 'benefit') {
                    $normMatrix[$i][$code] = $x / $ideal[$code];
                } else {
                    $normMatrix[$i][$code] = $antiIdeal[$code] / $x;
                }
            }
        }

        // 3. Weighted Normalized Matrix: v_ij = n_ij * w_j
        $vMatrix = [];
        $vAAI = [];
        $vAI = [];

        $sumAAI = 0;
        $sumAI = 0;

        foreach ($criteria as $c) {
            $code = $c->code;
            $w = (float) ($weights[$code] ?? 0.0);

            $vAAI[$code] = $normAAI[$code] * $w;
            $vAI[$code] = $normAI[$code] * $w;

            $sumAAI += $vAAI[$code];
            $sumAI += $vAI[$code];

            foreach ($alternatives as $i => $alt) {
                $vMatrix[$i][$code] = $normMatrix[$i][$code] * $w;
            }
        }

        // 4. Calculate S_i = sum of v_ij for each alternative
        $S = [];
        foreach ($alternatives as $i => $alt) {
            $s_i = 0;
            foreach ($criteria as $c) {
                $s_i += $vMatrix[$i][$c->code];
            }
            $S[$i] = $s_i;
        }

        // 5. Utility degrees: K_i^- (against Anti-Ideal) and K_i^+ (against Ideal)
        // K_i^- = S_i / S_aai
        // K_i^+ = S_i / S_ai
        $K_minus = [];
        $K_plus = [];

        foreach ($alternatives as $i => $alt) {
            $K_minus[$i] = $sumAAI > 0 ? ($S[$i] / $sumAAI) : 0;
            $K_plus[$i] = $sumAI > 0 ? ($S[$i] / $sumAI) : 0;
        }

        // 6. Utility functions: f(K_i^-) and f(K_i^+)
        // f(K_i^-) = K_i^+ / (K_i^+ + K_i^-)
        // f(K_i^+) = K_i^- / (K_i^+ + K_i^-)
        $f_K_minus = [];
        $f_K_plus = [];
        $f_K = [];

        foreach ($alternatives as $i => $alt) {
            $denom = $K_plus[$i] + $K_minus[$i];
            $f_K_minus[$i] = $denom > 0 ? ($K_plus[$i] / $denom) : 0;
            $f_K_plus[$i] = $denom > 0 ? ($K_minus[$i] / $denom) : 0;

            // 7. Overall Utility Degree / MARCOS Score:
            // f(K_i) = (K_i^+ + K_i^-) / (1 + (1 - f(K_i^+))/f(K_i^+) + (1 - f(K_i^-))/f(K_i^-))
            // Simplified standard MARCOS formula:
            // f(K_i) = (K_i^+ + K_i^-) / ( 1 + ( (1 - f(K_i^+))/f(K_i^+) ) + ( (1 - f(K_i^-))/f(K_i^-) ) )
            // Note: (1 - f(K_plus))/f_plus = f_minus / f_plus = K_plus / K_minus
            // Therefore denominator becomes: 1 + K_plus/K_minus + K_minus/K_plus
            // Which yields: f(K_i) = K_minus * f_K_minus + K_plus * f_K_plus (equivalent representation)
            $term1 = $f_K_plus[$i] > 0 ? ((1 - $f_K_plus[$i]) / $f_K_plus[$i]) : 0;
            $term2 = $f_K_minus[$i] > 0 ? ((1 - $f_K_minus[$i]) / $f_K_minus[$i]) : 0;
            $scoreDenom = 1 + $term1 + $term2;

            $score = $scoreDenom > 0 ? (($K_plus[$i] + $K_minus[$i]) / $scoreDenom) : 0;
            $f_K[$i] = round($score, 6);
        }

        // 8. Assemble results and rank
        $results = [];
        foreach ($alternatives as $i => $alt) {
            $results[] = [
                'id' => $alt['id'],
                'name' => $alt['name'],
                'product_type' => $alt['product_type'] ?? null,
                'category' => $alt['category'] ?? null,
                'equipment_family' => $alt['equipment_family'] ?? null,
                'equipment_family_key' => $alt['equipment_family_key'] ?? null,
                'slug' => $alt['slug'] ?? null,
                'image' => $alt['image'] ?? null,
                'score' => $f_K[$i],
                'S_i' => round($S[$i], 6),
                'K_minus' => round($K_minus[$i], 6),
                'K_plus' => round($K_plus[$i], 6),
                'criteria_values' => array_intersect_key($alt, array_flip($criteria->pluck('code')->toArray())),
            ];
        }

        // Sort descending by score
        usort($results, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        // Add 1-based rank
        foreach ($results as $index => &$res) {
            $res['rank'] = $index + 1;
        }

        return [
            'rankings' => $results,
            'trace' => [
                'ideal' => $ideal,
                'anti_ideal' => $antiIdeal,
                'sum_AAI' => round($sumAAI, 6),
                'sum_AI' => round($sumAI, 6),
                'normalized_matrix' => $normMatrix,
                'weighted_matrix' => $vMatrix,
            ],
        ];
    }
}
