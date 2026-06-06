<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'menu_key',
        'name',
        'parent_id',
        'icon',
        'url',
        'sort_order',
        'min_level',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'min_level'  => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function parent()
    {
        return $this->belongsTo(Menu::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Menu::class, 'parent_id');
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_menus')
                    ->withPivot('can_view', 'can_add', 'can_edit', 'can_delete', 'can_export');
    }
}
