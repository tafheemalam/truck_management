<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Signup extends Model
{
    public $timestamps = false;

    const CREATED_AT = 'created_at';

    protected $fillable = [
        'company_name',
        'contact_name',
        'email',
        'password_hash',
        'phone',
        'address',
        'message',
        'status',
        'selected_plan_id',
        'payment_type',
        'payment_status',
        'payment_intent_id',
        'payment_amount',
        'email_sent_at',
        'is_seen',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'created_at'    => 'datetime',
            'reviewed_at'   => 'datetime',
            'email_sent_at' => 'datetime',
            'is_seen'       => 'boolean',
            'payment_amount'=> 'decimal:2',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function plan()
    {
        return $this->belongsTo(PricingTier::class, 'selected_plan_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
