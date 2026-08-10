<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Company extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'email',
        'phone',
        'address',
        'status',
        'trial_start',
        'trial_end',
        'approved_by',
        'approved_at',
        'terminated_by',
        'terminated_at',
        'pricing_tier_id',
        'notes',
        'suspension_reason',
    ];

    protected $appends = [
        'days_left',
        'is_trial_expiring',
    ];

    protected function casts(): array
    {
        return [
            'trial_start'   => 'date',
            'trial_end'     => 'date',
            'approved_at'   => 'datetime',
            'terminated_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function pricingTier()
    {
        return $this->belongsTo(PricingTier::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function terminatedBy()
    {
        return $this->belongsTo(User::class, 'terminated_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Appended Attributes
    |--------------------------------------------------------------------------
    */

    public function getDaysLeftAttribute(): ?int
    {
        if (! $this->trial_end) {
            return null;
        }

        $days = (int) now()->startOfDay()->diffInDays($this->trial_end->startOfDay(), false);

        return max(0, $days);
    }

    public function getIsTrialExpiringAttribute(): bool
    {
        $daysLeft = $this->days_left;

        return $daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 7;
    }
}
