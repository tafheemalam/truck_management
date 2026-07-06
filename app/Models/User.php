<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'company_id',
        'role_id',
        'first_name',
        'last_name',
        'email',
        'password',
        'phone',
        'status',
        'last_login',
        'created_by',
        'two_factor_secret',
        'two_factor_enabled',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret', // never expose the encrypted TOTP secret in API responses
    ];

    protected $appends = [
        'full_name',
        'role_level',
        'is_super_admin',
        'company_name',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login'        => 'datetime',
            'password'          => 'hashed',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Appended Attributes
    |--------------------------------------------------------------------------
    */

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getRoleLevelAttribute(): int
    {
        return (int) optional($this->role)->level;
    }

    public function getIsSuperAdminAttribute(): bool
    {
        return (int) optional($this->role)->level === 1;
    }

    public function getCompanyNameAttribute(): ?string
    {
        return optional($this->company)->name;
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

    /*
    |--------------------------------------------------------------------------
    | Permission Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Return the merged role + user-override permissions for all menus.
     * Returns an array keyed by menu_key.
     */
    public function getPermissions(): array
    {
        // Role-level permissions
        $rolePerms = [];
        if ($this->role) {
            foreach ($this->role->menus as $menu) {
                $rolePerms[$menu->menu_key] = [
                    'can_view'   => (bool) $menu->pivot->can_view,
                    'can_add'    => (bool) $menu->pivot->can_add,
                    'can_edit'   => (bool) $menu->pivot->can_edit,
                    'can_delete' => (bool) $menu->pivot->can_delete,
                    'can_export' => (bool) $menu->pivot->can_export,
                ];
            }
        }

        // User-level overrides
        $userPerms = \DB::table('user_permissions')
            ->join('menus', 'menus.id', '=', 'user_permissions.menu_id')
            ->where('user_permissions.user_id', $this->id)
            ->select('menus.menu_key', 'user_permissions.*')
            ->get();

        foreach ($userPerms as $p) {
            $key = $p->menu_key;
            $rolePerms[$key] = [
                'can_view'   => $p->can_view   !== null ? (bool) $p->can_view   : ($rolePerms[$key]['can_view']   ?? false),
                'can_add'    => $p->can_add    !== null ? (bool) $p->can_add    : ($rolePerms[$key]['can_add']    ?? false),
                'can_edit'   => $p->can_edit   !== null ? (bool) $p->can_edit   : ($rolePerms[$key]['can_edit']   ?? false),
                'can_delete' => $p->can_delete !== null ? (bool) $p->can_delete : ($rolePerms[$key]['can_delete'] ?? false),
                'can_export' => $p->can_export !== null ? (bool) $p->can_export : ($rolePerms[$key]['can_export'] ?? false),
            ];
        }

        return $rolePerms;
    }
}
