<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ----------------------------------------------------------------
        // 1. Pricing Tiers
        // ----------------------------------------------------------------
        $tiers = [
            [
                'name'          => 'Starter',
                'description'   => 'Perfect for small operations',
                'price_monthly' => 29.99,
                'price_yearly'  => 299.99,
                'max_users'     => 3,
                'max_shipments' => 500,
                'features'      => 'Basic reporting,CSV export,Email support',
                'status'        => 'active',
            ],
            [
                'name'          => 'Professional',
                'description'   => 'For growing businesses',
                'price_monthly' => 79.99,
                'price_yearly'  => 799.99,
                'max_users'     => 10,
                'max_shipments' => 5000,
                'features'      => 'Advanced reporting,Excel & PDF export,Priority support',
                'status'        => 'active',
            ],
            [
                'name'          => 'Enterprise',
                'description'   => 'Unlimited scale',
                'price_monthly' => 199.99,
                'price_yearly'  => 1999.99,
                'max_users'     => -1,
                'max_shipments' => -1,
                'features'      => 'All features,Unlimited users,Custom reports,Dedicated support',
                'status'        => 'active',
            ],
        ];

        foreach ($tiers as $tier) {
            DB::table('pricing_tiers')->insertOrIgnore($tier);
        }

        // ----------------------------------------------------------------
        // 2. System Roles
        // ----------------------------------------------------------------
        $roles = [
            ['company_id' => null, 'name' => 'Super Admin', 'description' => 'System super administrator with full access',    'level' => 1, 'is_system' => 1],
            ['company_id' => null, 'name' => 'Admin',       'description' => 'Company administrator with full company access', 'level' => 2, 'is_system' => 1],
            ['company_id' => null, 'name' => 'Dispatcher',  'description' => 'Can create and manage shipments',                'level' => 3, 'is_system' => 1],
            ['company_id' => null, 'name' => 'Viewer',      'description' => 'Read-only access to shipments',                  'level' => 3, 'is_system' => 1],
            ['company_id' => null, 'name' => 'Client',      'description' => 'Client view and download access only',           'level' => 3, 'is_system' => 1],
        ];

        foreach ($roles as $role) {
            DB::table('roles')->insertOrIgnore($role);
        }

        // ----------------------------------------------------------------
        // 3. Menus
        // ----------------------------------------------------------------
        $menus = [
            ['menu_key' => 'dashboard',    'name' => 'Dashboard',              'parent_id' => null, 'icon' => 'bi-house-fill',       'url' => '/dashboard',           'sort_order' => 1,  'min_level' => 3],
            ['menu_key' => 'shipments',    'name' => 'Shipments',              'parent_id' => null, 'icon' => 'bi-truck',            'url' => '/shipments',           'sort_order' => 2,  'min_level' => 3],
            ['menu_key' => 'reports',      'name' => 'Reports',                'parent_id' => null, 'icon' => 'bi-bar-chart-fill',   'url' => '/reports',             'sort_order' => 3,  'min_level' => 3],
            ['menu_key' => 'users',        'name' => 'Users',                  'parent_id' => null, 'icon' => 'bi-people-fill',      'url' => '/users',               'sort_order' => 4,  'min_level' => 2],
            ['menu_key' => 'roles',        'name' => 'Roles & Permissions',    'parent_id' => null, 'icon' => 'bi-shield-fill',      'url' => '/roles',               'sort_order' => 5,  'min_level' => 2],
            ['menu_key' => 'sa_dashboard', 'name' => 'Dashboard',              'parent_id' => null, 'icon' => 'bi-speedometer2',     'url' => '/sa/dashboard',        'sort_order' => 6,  'min_level' => 1],
            ['menu_key' => 'sa_companies', 'name' => 'Companies',              'parent_id' => null, 'icon' => 'bi-building-fill',    'url' => '/sa/companies',        'sort_order' => 7,  'min_level' => 1],
            ['menu_key' => 'sa_signups',   'name' => 'Subscription Requests',  'parent_id' => null, 'icon' => 'bi-bell-fill',        'url' => '/sa/signups',          'sort_order' => 8,  'min_level' => 1],
            ['menu_key' => 'sa_pricing',   'name' => 'Packages',               'parent_id' => null, 'icon' => 'bi-tags-fill',        'url' => '/sa/pricing-tiers',    'sort_order' => 9,  'min_level' => 1],
            ['menu_key' => 'sa_discounts', 'name' => 'Discount Tokens',        'parent_id' => null, 'icon' => 'bi-percent',          'url' => '/sa/discounts',        'sort_order' => 10, 'min_level' => 1],
        ];

        foreach ($menus as $menu) {
            DB::table('menus')->insertOrIgnore($menu);
        }

        // Fetch menu IDs by key
        $menuIds = DB::table('menus')->pluck('id', 'menu_key');

        // ----------------------------------------------------------------
        // 4. Role Menu Permissions
        // ----------------------------------------------------------------
        $roleIds = DB::table('roles')->pluck('id', 'name');

        // Admin (role_id=2) — full company access (menus 1-5)
        $adminMenus = [
            [$roleIds['Admin'], $menuIds['dashboard'], 1, 0, 0, 0, 0],
            [$roleIds['Admin'], $menuIds['shipments'], 1, 1, 1, 1, 1],
            [$roleIds['Admin'], $menuIds['reports'],   1, 0, 0, 0, 1],
            [$roleIds['Admin'], $menuIds['users'],     1, 1, 1, 1, 0],
            [$roleIds['Admin'], $menuIds['roles'],     1, 1, 1, 1, 0],
        ];

        // Dispatcher (role_id=3) — shipments + reports
        $dispatcherMenus = [
            [$roleIds['Dispatcher'], $menuIds['dashboard'], 1, 0, 0, 0, 0],
            [$roleIds['Dispatcher'], $menuIds['shipments'], 1, 1, 1, 0, 0],
            [$roleIds['Dispatcher'], $menuIds['reports'],   1, 0, 0, 0, 1],
        ];

        // Viewer (role_id=4) — view only
        $viewerMenus = [
            [$roleIds['Viewer'], $menuIds['dashboard'], 1, 0, 0, 0, 0],
            [$roleIds['Viewer'], $menuIds['shipments'], 1, 0, 0, 0, 0],
            [$roleIds['Viewer'], $menuIds['reports'],   1, 0, 0, 0, 0],
        ];

        // Client (role_id=5) — view + export
        $clientMenus = [
            [$roleIds['Client'], $menuIds['dashboard'], 1, 0, 0, 0, 0],
            [$roleIds['Client'], $menuIds['shipments'], 1, 0, 0, 0, 1],
            [$roleIds['Client'], $menuIds['reports'],   1, 0, 0, 0, 1],
        ];

        $allRoleMenus = array_merge($adminMenus, $dispatcherMenus, $viewerMenus, $clientMenus);

        foreach ($allRoleMenus as [$roleId, $menuId, $view, $add, $edit, $delete, $export]) {
            DB::table('role_menus')->insertOrIgnore([
                'role_id'    => $roleId,
                'menu_id'    => $menuId,
                'can_view'   => $view,
                'can_add'    => $add,
                'can_edit'   => $edit,
                'can_delete' => $delete,
                'can_export' => $export,
            ]);
        }

        // ----------------------------------------------------------------
        // 5. Super Admin User
        // ----------------------------------------------------------------
        $saRoleId = $roleIds['Super Admin'];

        DB::table('users')->insertOrIgnore([
            'company_id' => null,
            'role_id'    => $saRoleId,
            'first_name' => 'Super',
            'last_name'  => 'Admin',
            'email'      => 'superadmin@cargobooking.com',
            'password'   => Hash::make('Admin@123'),
            'status'     => 'active',
        ]);

        $this->command->info('Database seeded successfully.');
        $this->command->info('Super Admin: superadmin@cargobooking.com / Admin@123');
    }
}
