<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * List all users in the authenticated user's company.
     */
    public function index(Request $request)
    {
        $companyId = $request->user()->company_id;

        $users = User::forCompany($companyId)
            ->with('role:id,name,level')
            ->orderBy('first_name')
            ->get(['id', 'company_id', 'role_id', 'first_name', 'last_name', 'email', 'phone', 'status', 'last_login', 'created_at']);

        return response()->json(['data' => $users]);
    }

    /**
     * Create a new user in the company.
     */
    public function store(Request $request)
    {
        $currentUser = $request->user();
        $companyId   = $currentUser->company_id;

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name'  => ['required', 'string', 'max:100'],
            'email'      => ['required', 'email', 'unique:users,email'],
            'password'   => ['required', 'string', 'min:8', 'regex:/[A-Z]/', 'regex:/[^A-Za-z0-9]/'],
            'phone'      => ['nullable', 'string', 'max:50'],
            'role_id'    => ['required', 'integer', 'exists:roles,id'],
            'status'     => ['nullable', 'in:active,inactive,suspended'],
        ]);

        // Ensure the chosen role belongs to this company or is a system role, and is not SA
        $role = Role::findOrFail($validated['role_id']);

        if ((int) $role->level === 1) {
            return response()->json([
                'message' => 'Cannot assign Super Admin role to company users.',
                'error'   => 'FORBIDDEN_ROLE',
            ], 403);
        }

        if ($role->company_id && (int) $role->company_id !== (int) $companyId) {
            return response()->json([
                'message' => 'Role does not belong to your company.',
                'error'   => 'INVALID_ROLE',
            ], 422);
        }

        $user = User::create([
            'company_id' => $companyId,
            'role_id'    => $validated['role_id'],
            'first_name' => $validated['first_name'],
            'last_name'  => $validated['last_name'],
            'email'      => $validated['email'],
            'password'   => Hash::make($validated['password']),
            'phone'      => $validated['phone'] ?? null,
            'status'     => $validated['status'] ?? 'active',
            'created_by' => $currentUser->id,
        ]);

        ActivityLog::record($request, 'create', 'user', $user->id, [
            'email' => $user->email,
            'role'  => $user->role?->name,
        ]);

        return response()->json([
            'data'    => $user->load('role:id,name,level'),
            'message' => 'User created successfully.',
        ], 201);
    }

    /**
     * Update an existing company user.
     */
    public function update(Request $request, int $id)
    {
        $currentUser = $request->user();
        $companyId   = $currentUser->company_id;

        $user = User::forCompany($companyId)->findOrFail($id);

        $validated = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'last_name'  => ['sometimes', 'required', 'string', 'max:100'],
            'email'      => ['sometimes', 'required', 'email', Rule::unique('users')->ignore($user->id)],
            'password'   => ['nullable', 'string', 'min:8', 'regex:/[A-Z]/', 'regex:/[^A-Za-z0-9]/'],
            'phone'      => ['nullable', 'string', 'max:50'],
            'role_id'    => ['sometimes', 'required', 'integer', 'exists:roles,id'],
            'status'     => ['nullable', 'in:active,inactive,suspended'],
        ]);

        // Prevent promoting to SA
        if (isset($validated['role_id'])) {
            $role = Role::findOrFail($validated['role_id']);

            if ((int) $role->level === 1) {
                return response()->json([
                    'message' => 'Cannot assign Super Admin role to company users.',
                    'error'   => 'FORBIDDEN_ROLE',
                ], 403);
            }

            if ($role->company_id && (int) $role->company_id !== (int) $companyId) {
                return response()->json([
                    'message' => 'Role does not belong to your company.',
                    'error'   => 'INVALID_ROLE',
                ], 422);
            }
        }

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        ActivityLog::record($request, 'update', 'user', $user->id, [
            'email'          => $user->email,
            'password_reset' => isset($validated['password']),
        ]);

        return response()->json([
            'data'    => $user->fresh()->load('role:id,name,level'),
            'message' => 'User updated successfully.',
        ]);
    }

    /**
     * Delete a company user.
     */
    public function destroy(Request $request, int $id)
    {
        $companyId = $request->user()->company_id;
        $user      = User::forCompany($companyId)->findOrFail($id);

        // Prevent self-deletion
        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
                'error'   => 'CANNOT_DELETE_SELF',
            ], 422);
        }

        ActivityLog::record($request, 'delete', 'user', $user->id, [
            'email' => $user->email,
            'name'  => $user->full_name,
        ]);

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'User deleted successfully.']);
    }
}
