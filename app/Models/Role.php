<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'name',
        'description',
        'level',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'level'     => 'integer',
            'is_system' => 'boolean',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function menus()
    {
        return $this->belongsToMany(Menu::class, 'role_menus')
                    ->withPivot('can_view', 'can_add', 'can_edit', 'can_delete', 'can_export');
    }
}
