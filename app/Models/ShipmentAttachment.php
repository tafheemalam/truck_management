<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShipmentAttachment extends Model
{
    protected $fillable = [
        'shipment_id',
        'original_name',
        'stored_path',
        'mime_type',
        'file_size',
        'uploaded_by',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
