<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    public const STATUSES = [
        'Open',
        'Dispatched',
        'Shipper',
        'On Route',
        'Empty',
        'Invoice Sent',
        'Invoice Paid',
        'Invoice Issue',
        'Receiver',
        'Cancel',
        'Delivered',
        'Trailer',
        'TONU',
        'Dispute',
        'Truck Breakdown',
        'BOL Received',
    ];

    protected $fillable = [
        'company_id',
        'order_no',
        'driver_name',
        'broker_name',
        'load_no',
        'truck_no',
        'trailer_no',
        'weight',
        'pickup_date',
        'delivery_date',
        'pickup_location',
        'delivery_location',
        'detention',
        'total_pay',
        'total_miles',
        'summary',
        'description',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'weight'        => 'decimal:2',
            'detention'     => 'decimal:2',
            'total_pay'     => 'decimal:2',
            'total_miles'   => 'decimal:2',
            'pickup_date'   => 'date',
            'delivery_date' => 'date',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assignedUsers()
    {
        return $this->belongsToMany(User::class, 'shipment_users')->select(['users.id', 'first_name', 'last_name']);
    }

    public function statusHistory()
    {
        return $this->hasMany(ShipmentStatusHistory::class)->orderBy('changed_at', 'desc');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }
}
