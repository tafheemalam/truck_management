<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActivityLog extends Model
{
    public $timestamps = false;

    protected $table = 'activity_log';

    protected $fillable = [
        'user_id', 'company_id', 'action',
        'entity_type', 'entity_id', 'details', 'ip_address',
    ];

    protected $casts = ['created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Write an audit entry from the current request context.
     *
     * @param Request     $request
     * @param string      $action      e.g. 'create', 'update', 'delete', 'login', 'logout'
     * @param string      $entityType  e.g. 'shipment', 'user', 'role', 'company'
     * @param int|null    $entityId
     * @param array       $details     Extra context stored as JSON
     */
    public static function record(
        Request $request,
        string $action,
        string $entityType,
        ?int $entityId = null,
        array $details = []
    ): void {
        try {
            $user = $request->user();

            static::create([
                'user_id'     => $user?->id,
                'company_id'  => $user?->company_id,
                'action'      => $action,
                'entity_type' => $entityType,
                'entity_id'   => $entityId,
                'details'     => $details ? json_encode($details) : null,
                'ip_address'  => $request->ip(),
            ]);
        } catch (\Throwable) {
            // Logging must never break the main request
        }
    }
}
