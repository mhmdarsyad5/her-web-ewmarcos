<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Product extends Model
{
    use \App\Traits\LogsModelActivity;
    use HasFactory;

    /**
     * The attributes that aren't mass assignable.
     */
    protected $guarded = [];

    /**
     * Cast attributes.
     */
    protected $casts = [
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'images' => 'array',
        'specifications' => 'array',
        'min_capacity_kg' => 'integer',
        'max_capacity_kg' => 'integer',
        'max_lift_height_mm' => 'integer',
    ];

    /**
     * Auto-generate slug from Indonesian name.
     */
    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->slug)) {
                $product->slug = Str::slug($product->name_id);
            }
        });

        static::updating(function (Product $product) {
            if ($product->isDirty('name_id')) {
                $product->slug = Str::slug($product->name_id);
            }
        });
    }

    /**
     * Get thumbnail (first image).
     */
    public function getThumbnailAttribute(): ?string
    {
        return $this->images[0] ?? null;
    }

    /**
     * Get final price (sale or normal).
     */
    public function getFinalPriceAttribute(): float
    {
        return (float) ($this->sale_price ?? $this->price);
    }

    /**
     * Get product name (alias for name_id for easier access)
     */
    public function getNameAttribute(): ?string
    {
        return $this->attributes['name_id'] ?? null;
    }

    /**
     * Get product description (alias for description_id for easier access)
     */
    public function getDescriptionAttribute(): ?string
    {
        return $this->attributes['description_id'] ?? null;
    }

    /**
     * Set product name (map to name_id field)
     */
    public function setNameAttribute(?string $value): void
    {
        $this->attributes['name_id'] = $value;
    }

    /**
     * Set product description (map to description_id field)
     */
    public function setDescriptionAttribute(?string $value): void
    {
        $this->attributes['description_id'] = $value;
    }

    /**
     * Relationship to DSSCriteria (many-to-many)
     */
    public function dssCriteria(): BelongsToMany
    {
        return $this->belongsToMany(DSSCriteria::class, 'dss_criteria_product', 'product_id', 'dss_criteria_id');
    }

    /**
     * Relationship to ProductType (belongsTo)
     */
    public function typeRelation(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ProductType::class, 'product_type', 'slug');
    }
}
