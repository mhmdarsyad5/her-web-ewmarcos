<?php

namespace App\Services;

use App\Models\McdmCriterion;
use App\Models\Product;
use App\Models\RecommendationLog;
use App\Services\Mcdm\EntropyWeightService;
use App\Services\Mcdm\MarcosService;
use Illuminate\Support\Str;

class RecommendationService
{
    public function __construct(
        protected EntropyWeightService $entropyService,
        protected MarcosService $marcosService
    ) {}

    /**
     * Run recommendation workflow: Hard Filter -> Global EWM -> MARCOS -> Log -> Output.
     */
    public function recommend(array $inputs): array
    {
        $workEnv = $inputs['work_environment'] ?? 'indoor_ventilated';
        $materialType = $inputs['material_type'] ?? 'general';
        $weightRaw = $inputs['weight'] ?? $inputs['berat'] ?? null;
        $heightRaw = $inputs['height'] ?? $inputs['tinggi'] ?? null;
        $weightKg = ($weightRaw !== null && $weightRaw !== '') ? (float) $weightRaw : null;
        $heightM = ($heightRaw !== null && $heightRaw !== '') ? (float) $heightRaw : null;
        $heightMm = $heightM !== null ? $heightM * 1000 : null;
        $aisleWidthM = isset($inputs['aisle_width']) && $inputs['aisle_width'] !== '' ? (float) $inputs['aisle_width'] : null;
        $aisleWidthMm = $aisleWidthM !== null ? $aisleWidthM * 1000 : null;
        $rampCondition = $inputs['ramp_condition'] ?? 'flat';

        // Material characteristics logic (ISO 3691-1, HACCP/GMP, NFPA 505)
        $isFoodPharma = ($materialType === 'food_pharma');
        $isChemicalFlammable = ($materialType === 'chemical_flammable');
        $isHeavyConstruction = ($materialType === 'heavy_construction');

        // Most Restrictive Rule: If material is food/pharma or chemical/flammable OR warehouse is indoor_clean -> NO Diesel!
        $mustBeZeroEmission = ($workEnv === 'indoor_clean') || $isFoodPharma || $isChemicalFlammable;

        // Material Load Center & Attachment Derating Multiplier (ISO 3691-1)
        // Standard pallets: K_mat = 1.00 (LC = 500mm, standard forks)
        // Chemical / Paper Roll / Drum: K_mat = 1.20 (clamp attachment ~350kg + forward load center shift to ~650mm)
        // Heavy / Long Construction: K_mat = 1.15 (long load overhang shift)
        $kMat = 1.0;
        if ($isChemicalFlammable) {
            $kMat = 1.20;
        } elseif ($isHeavyConstruction) {
            $kMat = 1.15;
        }

        $effectiveWeightKg = $weightKg !== null ? ($weightKg * $kMat) : null;

        // 1. Fetch Active Criteria
        $criteria = McdmCriterion::where('is_active', true)->orderBy('sort_order')->get();
        if ($criteria->count() === 0) {
            // fallback default criteria
            $criteria = collect([
                new McdmCriterion(['code' => 'LC', 'name' => 'Load Capacity', 'type' => 'benefit']),
                new McdmCriterion(['code' => 'LH', 'name' => 'Lift Height', 'type' => 'benefit']),
                new McdmCriterion(['code' => 'SW', 'name' => 'Service Weight', 'type' => 'cost']),
                new McdmCriterion(['code' => 'FP', 'name' => 'Footprint', 'type' => 'cost']),
                new McdmCriterion(['code' => 'TR', 'name' => 'Turning Radius', 'type' => 'cost']),
                new McdmCriterion(['code' => 'OT', 'name' => 'Operator Type', 'type' => 'benefit']),
                new McdmCriterion(['code' => 'GD', 'name' => 'Gradeability', 'type' => 'benefit']),
                new McdmCriterion(['code' => 'TS', 'name' => 'Travel Speed', 'type' => 'benefit']),
                new McdmCriterion(['code' => 'BV', 'name' => 'Battery Voltage', 'type' => 'benefit']),
                new McdmCriterion(['code' => 'BC', 'name' => 'Battery Capacity', 'type' => 'benefit']),
            ]);
        }

        // 2. Global EWM: Calculate objective weights across the ENTIRE catalog of active products
        // This ensures weights reflect true domain variability and avoids 0% weights caused by local filtering.
        $allActiveProducts = Product::where('is_active', true)->get();
        $globalAlternatives = [];
        foreach ($allActiveProducts as $p) {
            $globalAlternatives[] = $this->mapProductToCriteria($p);
        }

        $ewmResult = $this->entropyService->calculate($globalAlternatives, $criteria);
        $weights = $ewmResult['weights'];

        // 3. Stage 1: Hard Filtering (Constraint Screening for feasible warehouse machines)
        $products = $allActiveProducts->filter(function (Product $prod) use ($workEnv, $mustBeZeroEmission, $isHeavyConstruction, $effectiveWeightKg, $heightM, $heightMm, $aisleWidthMm, $rampCondition) {
            $nameLower = strtolower($prod->name_id ?? '');
            $energyType = $prod->energy_type ?? '';
            $operatingEnv = $prod->operating_environment ?? 'both';
            $prodType = strtolower($prod->product_type ?? '');

            // 3.1 Work Environment & Material Emission Filter (Intersection Rule)
            if ($mustBeZeroEmission) {
                // Must be Zero Emission (Electric or Lithium-Ion). NO DIESEL!
                if ($energyType === 'Diesel' || $operatingEnv === 'outdoor') {
                    return false;
                }
            } elseif ($workEnv === 'indoor_ventilated') {
                // Allows Diesel & Electric, but exclude extreme outdoor machines (container handlers, rough terrain)
                if (str_contains($nameLower, 'rough terrain') || str_contains($nameLower, 'container') || str_contains($nameLower, 'reach stacker')) {
                    return false;
                }
            } elseif ($workEnv === 'outdoor') {
                // Exclude pure indoor machines (pallet trucks/stackers, reach trucks that have tiny polyurethane wheels)
                if ($operatingEnv === 'indoor') {
                    return false;
                }
            }

            // 3.2 Heavy Construction / Heavy Load Suitability
            if ($isHeavyConstruction) {
                // Exclude pedestrian light walkie trucks and tiny stackers that cannot handle rough long structural loads
                if (str_contains($prodType, 'pallet-truck') || str_contains($nameLower, 'mini walkie')) {
                    return false;
                }
            }

            // 3.3 Load Capacity check with Residual Capacity Derating (ISO 22915-2 / ISO 3691-1 / Permenaker No. 8/2020)
            // When lifting to higher racks (H > 3.3m), residual capacity decreases due to elevated Combined Center of Gravity
            // and mast deflection (Class 1 Lever / see-saw principle). Machines operating at nominal capacity at high elevations
            // present severe forward tip-over hazards.
            if ($effectiveWeightKg !== null && $effectiveWeightKg > 0) {
                $maxCap = (float) ($prod->load_capacity_max ?? $prod->max_capacity_kg ?? 0);
                $minNominalCap = $this->calculateRequiredNominalCapacity($effectiveWeightKg, $heightM ?? 3.0);

                if ($maxCap < $minNominalCap) {
                    return false;
                }

                // Upper limit to prevent excessive overspecification
                $upperLimit = max($minNominalCap * 1.8, $minNominalCap + 4000);
                if ($maxCap > $upperLimit) {
                    return false;
                }
            }

            // 3.3 Lift Height check
            if ($heightMm !== null) {
                $maxLift = (float) ($prod->lift_height_max ?? $prod->max_lift_height_mm ?? 0);
                if ($heightMm == 0 && $maxLift > 200) {
                    return false; // Pallet truck range only
                }
                if ($heightMm > 0 && $maxLift < $heightMm) {
                    return false;
                }
            }

            // 3.4 Aisle Width check (turning radius must be <= aisle width if aisle width specified)
            if ($aisleWidthMm !== null && $aisleWidthMm > 0) {
                $trMin = (float) ($prod->turning_radius_min ?? 0);
                if ($trMin > 0 && $trMin > $aisleWidthMm) {
                    return false;
                }
            }

            // 3.5 Ramp Condition check (Gradeability)
            if ($rampCondition === 'ramp') {
                $gdMax = (float) ($prod->gradeability_max ?? 0);
                if ($gdMax > 0 && $gdMax < 10) {
                    return false;
                }
            }

            return true;
        })->values();

        // If no products match hard filter, mark fallback and compute human-readable reasons
        $isFallback = false;
        $fallbackReasons = [];
        if ($products->count() === 0) {
            $isFallback = true;

            $envEligible = $allActiveProducts->filter(function (Product $prod) use ($mustBeZeroEmission) {
                if ($mustBeZeroEmission) {
                    return ($prod->energy_type ?? '') !== 'Diesel' && ($prod->operating_environment ?? 'both') !== 'outdoor';
                }

                return true;
            });

            $maxCatCap = (float) ($envEligible->max('load_capacity_max') ?? $allActiveProducts->max('load_capacity_max') ?? 0);
            $maxCatLiftMm = (float) ($envEligible->max('lift_height_max') ?? $allActiveProducts->max('lift_height_max') ?? 0);

            if ($effectiveWeightKg !== null && $effectiveWeightKg > 0) {
                $minNominalCap = $this->calculateRequiredNominalCapacity($effectiveWeightKg, $heightM ?? 3.0);
                if ($minNominalCap > $maxCatCap && $maxCatCap > 0) {
                    $fallbackReasons[] = 'Kebutuhan kapasitas nominal minimum ('.number_format(round($minNominalCap), 0, ',', '.').' kg setelah faktor material dan derating ketinggian) melebihi kapasitas maksimum unit yang tersedia ('.number_format($maxCatCap, 0, ',', '.').' kg).';
                }
            }

            if ($heightMm !== null && $heightMm > $maxCatLiftMm && $maxCatLiftMm > 0) {
                $fallbackReasons[] = 'Tinggi angkat rak yang diminta ('.number_format($heightM, 1, ',', '.').' meter) melebihi batas tinggi angkat maksimum di katalog ('.number_format($maxCatLiftMm / 1000, 1, ',', '.').' meter).';
            }

            if ($aisleWidthMm !== null && $aisleWidthMm > 0) {
                $minTrInCat = (float) ($envEligible->where('turning_radius_min', '>', 0)->min('turning_radius_min') ?? 0);
                if ($minTrInCat > 0 && $aisleWidthMm < $minTrInCat) {
                    $fallbackReasons[] = 'Estimasi lebar lorong ('.number_format($aisleWidthM, 1, ',', '.').' meter) lebih sempit dari radius putar minimum unit yang tersedia ('.number_format($minTrInCat / 1000, 2, ',', '.').' meter).';
                }
            }

            if ($mustBeZeroEmission) {
                $fallbackReasons[] = 'Regulasi emisi K3 (area tertutup sensitif / pangan / kimia) mewajibkan unit Full Listrik atau Lithium-Ion, sehingga unit berkapasitas besar bertenaga Diesel dieliminasi.';
            }

            if (empty($fallbackReasons)) {
                $fallbackReasons[] = 'Tidak terdapat unit yang secara bersamaan memenuhi kombinasi kapasitas beban, tinggi angkat, lebar lorong, dan syarat tanjakan yang Anda masukkan.';
            }

            $products = $allActiveProducts
                ->sortByDesc(fn (Product $p) => (float) ($p->load_capacity_max ?? 0))
                ->take(30)
                ->values();

            $envEligible = $allActiveProducts->filter(function (Product $prod) use ($mustBeZeroEmission) {
                if ($mustBeZeroEmission) {
                    return ($prod->energy_type ?? '') !== 'Diesel' && ($prod->operating_environment ?? 'both') !== 'outdoor';
                }

                return true;
            });

            $maxCatCap = (float) ($envEligible->max('load_capacity_max') ?? $allActiveProducts->max('load_capacity_max') ?? 0);
            $maxCatLiftMm = (float) ($envEligible->max('lift_height_max') ?? $allActiveProducts->max('lift_height_max') ?? 0);

            if ($effectiveWeightKg !== null && $effectiveWeightKg > 0) {
                $minNominalCap = $this->calculateRequiredNominalCapacity($effectiveWeightKg, $heightM ?? 3.0);
                if ($minNominalCap > $maxCatCap && $maxCatCap > 0) {
                    $fallbackReasons[] = 'Kebutuhan kapasitas nominal minimum (' . number_format(round($minNominalCap), 0, ',', '.') . ' kg setelah faktor material dan derating ketinggian) melebihi kapasitas maksimum unit yang tersedia (' . number_format($maxCatCap, 0, ',', '.') . ' kg).';
                }
            }

            if ($heightMm !== null && $heightMm > $maxCatLiftMm && $maxCatLiftMm > 0) {
                $fallbackReasons[] = 'Tinggi angkat rak yang diminta (' . number_format($heightM, 1, ',', '.') . ' meter) melebihi batas tinggi angkat maksimum di katalog (' . number_format($maxCatLiftMm / 1000, 1, ',', '.') . ' meter).';
            }

            if ($aisleWidthMm !== null && $aisleWidthMm > 0) {
                $minTrInCat = (float) ($envEligible->where('turning_radius_min', '>', 0)->min('turning_radius_min') ?? 0);
                if ($minTrInCat > 0 && $aisleWidthMm < $minTrInCat) {
                    $fallbackReasons[] = 'Estimasi lebar lorong (' . number_format($aisleWidthM, 1, ',', '.') . ' meter) lebih sempit dari radius putar minimum unit yang tersedia (' . number_format($minTrInCat / 1000, 2, ',', '.') . ' meter).';
                }
            }

            if ($mustBeZeroEmission) {
                $fallbackReasons[] = 'Regulasi emisi K3 (area tertutup sensitif / pangan / kimia) mewajibkan unit Full Listrik atau Lithium-Ion, sehingga unit berkapasitas besar bertenaga Diesel dieliminasi.';
            }

            if (empty($fallbackReasons)) {
                $fallbackReasons[] = 'Tidak terdapat unit yang secara bersamaan memenuhi kombinasi kapasitas beban, tinggi angkat, lebar lorong, dan syarat tanjakan yang Anda masukkan.';
            }

            $products = $allActiveProducts
                ->sortByDesc(fn (Product $p) => (float) ($p->load_capacity_max ?? 0))
                ->take(30)
                ->values();
        }

        // 4. Prepare Decision Matrix for Feasible Candidates
        $candidateAlternatives = [];
        foreach ($products as $p) {
            $candidateAlternatives[] = $this->mapProductToCriteria($p);
        }

        // 5. Calculate Scores and Ranking with MARCOS using Global EWM Weights
        $marcosResult = $this->marcosService->score($candidateAlternatives, $criteria, $weights);

        // 6. Log the recommendation
        $topProduct = $marcosResult['rankings'][0] ?? null;
        if ($topProduct) {
            RecommendationLog::create([
                'product_id' => $topProduct['id'],
                'input_parameters' => $inputs,
                'weights' => $weights,
                'scores' => array_column($marcosResult['rankings'], 'score', 'id'),
                'trace' => [
                    'entropy' => $ewmResult,
                    'marcos' => $marcosResult['trace'],
                    'fallback_applied' => $isFallback,
                    'global_population_count' => count($globalAlternatives),
                ],
            ]);
        }

        // Calculate available families from candidate alternatives
        $familyCounts = [];
        foreach ($marcosResult['rankings'] as $r) {
            $fam = $r['equipment_family'] ?? 'Counterbalance Forklift';
            $familyCounts[$fam] = ($familyCounts[$fam] ?? 0) + 1;
        }

        $availableFamilies = [];

        foreach ($familyCounts as $famName => $cnt) {
            $availableFamilies[] = [
                'key' => Str::slug($famName, '_'),
                'label' => $famName,
                'count' => $cnt,
            ];
        }

        return [
            'success' => true,
            'is_fallback' => $isFallback,
            'fallback_reasons' => $fallbackReasons,
            'total_candidates' => count($candidateAlternatives),
            'total_population' => count($globalAlternatives),
            'available_families' => $availableFamilies,
            'criteria' => $criteria->map(fn ($c) => [
                'code' => $c->code,
                'name' => $c->name,
                'type' => $c->type,
                'weight' => $weights[$c->code] ?? 0,
            ]),
            'weights' => $weights,
            'k3_derating' => [
                'payload_kg' => $weightKg,
                'effective_payload_kg' => $effectiveWeightKg ? round($effectiveWeightKg) : null,
                'material_type' => $materialType,
                'material_factor' => $kMat,
                'must_be_zero_emission' => $mustBeZeroEmission,
                'lift_height_m' => $heightM,
                'residual_factor' => $this->getResidualCapacityFactor($heightM ?? 3.0),
                'required_nominal_kg' => $effectiveWeightKg ? round($this->calculateRequiredNominalCapacity($effectiveWeightKg, $heightM ?? 3.0)) : null,
                'standards' => 'ISO 22915-2 / ISO 3691-1 / HACCP-GMP / Permenaker No. 8/2020',
            ],
            'entropy_trace' => $ewmResult,
            'marcos_trace' => $marcosResult['trace'],
            'results' => $marcosResult['rankings'],
        ];
    }

    /**
     * Map product model to standardized MCDM criteria values.
     */
    protected function mapProductToCriteria(Product $p): array
    {
        $family = $this->determineEquipmentFamily($p);

        return [
            'id' => $p->id,
            'name' => $p->name_id,
            'slug' => $p->slug,
            'product_type' => $p->product_type,
            'category' => $p->category,
            'equipment_family' => $family,
            'equipment_family_key' => Str::slug($family, '_'),
            'image' => $p->thumbnail ? asset('storage/'.$p->thumbnail) : null,
            'images' => $p->images,
            'price' => $p->price,
            'description' => $p->description_id,
            'operator_type' => $p->operator_type,

            // Criteria values (numeric)
            // C1: LC (kg) - Benefit (max capacity)
            'LC' => (float) ($p->load_capacity_max ?? $p->load_capacity_min ?? 1000),

            // C2: LH (mm) - Benefit (max lift height)
            'LH' => (float) ($p->lift_height_max ?? $p->lift_height_min ?? 0),

            // C3: SW (kg) - Cost (lower service weight is easier on floor)
            'SW' => (float) ($p->service_weight_min ?? $p->service_weight_max ?? 2000),

            // C4: FP (m3) - Cost (smaller footprint volume saves warehouse aisle/dock space)
            'FP' => (float) ($p->footprint_min ?? $p->footprint_max ?? 5.0),

            // C5: TR (mm) - Cost (smaller turning radius navigates tighter aisles)
            'TR' => (float) ($p->turning_radius_min ?? $p->turning_radius_max ?? 2000),

            // C6: OT (Operator Type Score) - Benefit (1 = Pedestrian, 2 = Standing, 3 = Seated)
            'OT' => $this->scoreOperatorType($p->operator_type),

            // C7: GD (%) - Benefit (higher gradeability climbs ramps better)
            'GD' => (float) ($p->gradeability_max ?? $p->gradeability_min ?? 10),

            // C8: TS (km/h) - Benefit (faster speed improves throughput)
            'TS' => (float) ($p->travel_speed_max ?? $p->travel_speed_min ?? 10),

            // C9: BV (V) - Benefit (higher voltage = higher heavy-duty efficiency)
            'BV' => (float) ($p->battery_voltage_max ?? $p->battery_voltage_min ?? 48),

            // C10: BC (Ah) - Benefit (higher capacity = longer battery cycle)
            'BC' => (float) ($p->battery_capacity_max ?? $p->battery_capacity_min ?? 200),
        ];
    }

    protected function scoreOperatorType(?string $type): float
    {
        if (! $type) {
            return 1.0;
        }
        $type = strtolower($type);
        if (str_contains($type, 'seated')) {
            return 3.0;
        }
        if (str_contains($type, 'standing')) {
            return 2.0;
        }

        return 1.0;
    }

    /**
     * Calculate residual capacity factor based on ISO 22915-2 / ANSI B56.1 / FEM 4.004 standards.
     * Standard test lift height is H0 = 3.3m (100% rated capacity).
     * Above 3.3m, mast deflection and elevation of Combined Center of Gravity causes progressive derating (~10% per meter).
     */
    public function getResidualCapacityFactor(float $heightM): float
    {
        if ($heightM <= 3.3) {
            return 1.0;
        }

        return max(0.40, 1.0 - 0.10 * ($heightM - 3.3));
    }

    /**
     * Calculate required nominal capacity considering lift height derating (Residual Capacity K3 rule).
     * Required Nominal = Payload / Residual Factor
     */
    public function calculateRequiredNominalCapacity(float $weightKg, float $heightM): float
    {
        $factor = $this->getResidualCapacityFactor($heightM);

        return $weightKg / $factor;
    }

    /**
     * Map product to standard material handling equipment family.
     */
    public function determineEquipmentFamily(Product $p): string
    {
        $n = strtolower($p->name_id ?? '');
        $pt = strtolower($p->product_type ?? '');
        $cat = strtolower($p->category ?? '');

        if (str_contains($n, 'pallet truck') || $pt === 'pallet-truck' || str_contains($cat, 'pallet truck')) {
            return 'Pallet Truck';
        }
        if (str_contains($n, 'stacker') || $pt === 'pallet-stacker' || str_contains($cat, 'pallet stacker')) {
            return 'Pallet Stacker';
        }
        if (str_contains($n, 'reach truck') || $pt === 'reach-truck' || str_contains($cat, 'reach truck')) {
            return 'Reach Truck';
        }
        if (str_contains($n, 'vna') || str_contains($n, 'turret') || str_contains($n, 'order picker') || str_contains($cat, 'narrow aisle') || str_contains($cat, 'order picker')) {
            return 'Very Narrow Aisle (VNA) / Order Picker';
        }
        if (str_contains($n, 'tow tractor') || str_contains($cat, 'tow tractor')) {
            return 'Tow Tractor';
        }
        if (str_contains($n, 'boom lift') || str_contains($n, 'scissor') || str_contains($n, 'aerial') || str_contains($n, 'mast lift') || str_contains($cat, 'aerial platform')) {
            return 'Aerial Platform';
        }
        if (str_contains($n, 'container') || str_contains($n, 'reach stacker')) {
            return 'Container Handler';
        }
        if (str_contains($n, 'rough terrain') || str_contains($cat, 'rough terrain')) {
            return 'Rough Terrain Forklift';
        }

        return 'Counterbalance Forklift';
    }
}
