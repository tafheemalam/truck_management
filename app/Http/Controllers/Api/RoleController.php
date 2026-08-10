<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    /**
     * List roles available to the company (system + company-specific).
     */
    public function index(Request $request)
    {
        $companyId = $request->user()->company_id;

        $roles = Role::where(function ($q) use ($companyId) {
                $q->whereNull('company_id') // global system roles
                  ->orWhere(function ($q2) use ($companyId) {
                      $q2->where('company_id', $companyId)
                         ->where('is_system', false); // custom company roles only
                  });
            })
            ->where('level', '>=', 2) // exclude SA role
            ->withCount(['users' => fn ($q) => $q->where('company_id', $companyId)])
            ->orderBy('level')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $roles]);
    }

    /**
     * Create a custom role for the company.
     */
    public function store(Request $request)
    {
        $companyId = $request->user()->company_id;

        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'level'       => ['nullable', 'integer', 'in:2,3'],
        ]);

        $role = Role::create([
            'company_id'  => $companyId,
            'name'        => $validated['name'],
            'description' => $validated['description'] ?? null,
            'level'       => $validated['level'] ?? 3,
            'is_system'   => false,
        ]);

        return response()->json([
            'data'    => $role,
            'message' => 'Role created successfully.',
        ], 201);
    }

    /**
     * Update a company role.
     */
    public function update(Request $request, int $id)
    {
        $companyId = $request->user()->company_id;
        $role      = Role::where('company_id', $companyId)->findOrFail($id);

        if ($role->is_system) {
            return response()->json([
                'message' => 'System roles cannot be modified.',
                'error'   => 'SYSTEM_ROLE',
            ], 422);
        }

        $validated = $request->validate([
            'name'        => ['sometimes', 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'level'       => ['nullable', 'integer', 'in:2,3'],
        ]);

        $role->update($validated);

        return response()->json([
            'data'    => $role->fresh(),
            'message' => 'Role updated successfully.',
        ]);
    }

    /**
     * Delete a company role.
     */
    public function destroy(Request $request, int $id)
    {
        $companyId = $request->user()->company_id;
        $role      = Role::where('company_id', $companyId)->findOrFail($id);

        if ($role->is_system) {
            return response()->json([
                'message' => 'System roles cannot be deleted.',
                'error'   => 'SYSTEM_ROLE',
            ], 422);
        }

        if ($role->users()->count() > 0) {
            return response()->json([
                'message' => 'Cannot delete role with assigned users.',
                'error'   => 'ROLE_HAS_USERS',
            ], 422);
        }

        $role->menus()->detach();
        $role->delete();

        return response()->json(['message' => 'Role deleted successfully.']);
    }

    /**
     * Get permissions for a role.
     */
    public function permissions(Request $request, int $id)
    {
        $companyId = $request->user()->company_id;

        // Allow viewing permissions for system roles too
        $role = Role::where(function ($q) use ($companyId) {
                $q->whereNull('company_id')->orWhere('company_id', $companyId);
            })
            ->where('level', '>=', 2)
            ->findOrFail($id);

        $menus = Menu::where('min_level', '>=', 2) // company menus only
            ->orderBy('sort_order')
            ->get();

        $roleMenus = DB::table('role_menus')
            ->where('role_id', $id)
            ->get()
            ->keyBy('menu_id');

        $permissions = $menus->map(function (Menu $menu) use ($roleMenus) {
            $perms = $roleMenus->get($menu->id);

            return [
                'menu_id'    => $menu->id,
                'menu_key'   => $menu->menu_key,
                'menu_name'  => $menu->name,
                'can_view'   => $perms ? (bool) $perms->can_view   : false,
                'can_add'    => $perms ? (bool) $perms->can_add    : false,
                'can_edit'   => $perms ? (bool) $perms->can_edit   : false,
                'can_delete' => $perms ? (bool) $perms->can_delete : false,
                'can_export' => $perms ? (bool) $perms->can_export : false,
            ];
        });

        return response()->json([
            'data' => [
                'role'        => $role,
                'permissions' => $permissions,
            ],
        ]);
    }

    /**
     * Save permissions for a role.
     */
    public function updatePermissions(Request $request, int $id)
    {
        $companyId = $request->user()->company_id;

        $role = Role::where(function ($q) use ($companyId) {
                $q->whereNull('company_id')->orWhere('company_id', $companyId);
            })
            ->where('level', '>=', 2)
            ->findOrFail($id);

        $request->validate([
            'permissions'              => ['required', 'array'],
            'permissions.*.menu_id'   => ['required', 'integer', 'exists:menus,id'],
            'permissions.*.can_view'   => ['boolean'],
            'permissions.*.can_add'    => ['boolean'],
            'permissions.*.can_edit'   => ['boolean'],
            'permissions.*.can_delete' => ['boolean'],
            'permissions.*.can_export' => ['boolean'],
        ]);

        foreach ($request->input('permissions') as $perm) {
            DB::table('role_menus')->updateOrInsert(
                ['role_id' => $role->id, 'menu_id' => $perm['menu_id']],
                [
                    'can_view'   => $perm['can_view']   ?? false,
                    'can_add'    => $perm['can_add']    ?? false,
                    'can_edit'   => $perm['can_edit']   ?? false,
                    'can_delete' => $perm['can_delete'] ?? false,
                    'can_export' => $perm['can_export'] ?? false,
                ]
            );
        }

        return response()->json(['message' => 'Permissions updated successfully.']);
    }
}
