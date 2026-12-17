<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class McdmCriterion
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type // benefit or cost
 * @property int $sort_order
 * @property bool $is_active
 * @property float|null $override_weight
 */
class McdmCriterion extends Model
{
    use HasFactory;

    protected $table = 'mcdm_criteria';

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'override_weight' => 'float',
    ];
}
