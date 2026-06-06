<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Discount extends Model
{
    public $timestamps = false;

    const CREATED_AT = 'created_at';

    protected $fillable = [
        'code',
        'description',
        'discount_type',
        'discount_value',
        'valid_from',
        'valid_to',
        'max_uses',
        'current_uses',
        'status',
    ];

    protected $appends = ['is_expired'];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'valid_from'     => 'date',
            'valid_to'       => 'date',
            'max_uses'       => 'integer',
            'current_uses'   => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Appended Attributes
    |--------------------------------------------------------------------------
    */

    public function getIsExpiredAttribute(): bool
    {
        if (! $this->valid_to) {
            return false;
        }

        return $this->valid_to->isPast();
    }
}
