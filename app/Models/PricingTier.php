<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PricingTier extends Model
{
    public $timestamps = false;

    const CREATED_AT = 'created_at';

    protected $fillable = [
        'name',
        'description',
        'price_monthly',
        'price_yearly',
        'max_users',
        'max_shipments',
        'features',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly'  => 'decimal:2',
            'price_yearly'   => 'decimal:2',
            'max_users'      => 'integer',
            'max_shipments'  => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Features: stored as comma-separated string, accessed as array
    |--------------------------------------------------------------------------
    */

    public function getFeaturesAttribute(?string $value): array
    {
        if (empty($value)) {
            return [];
        }

        return array_map('trim', explode(',', $value));
    }

    public function setFeaturesAttribute(array|string $value): void
    {
        if (is_array($value)) {
            $this->attributes['features'] = implode(',', $value);
        } else {
            $this->attributes['features'] = $value;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function companies()
    {
        return $this->hasMany(Company::class);
    }

    public function signups()
    {
        return $this->hasMany(Signup::class, 'selected_plan_id');
    }
}
