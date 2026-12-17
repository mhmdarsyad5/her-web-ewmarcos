<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class RecommendationLog
 *
 * @property int $id
 * @property int $product_id
 * @property array $input_parameters
 * @property array|null $weights
 * @property array $scores
 * @property array|null $trace
 */
class RecommendationLog extends Model
{
    use HasFactory;

    protected $table = 'recommendation_logs';

    protected $guarded = [];

    protected $casts = [
        'input_parameters' => 'array',
        'weights' => 'array',
        'scores' => 'array',
        'trace' => 'array',
    ];

    public function product(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
