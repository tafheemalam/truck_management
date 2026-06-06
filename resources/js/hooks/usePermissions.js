import { useAuth } from '../contexts/AuthContext';

/**
 * Returns a hasPermission(menuKey, perm) function.
 * - Super Admin: always true for sa_* menus, false for company menus.
 * - Company users: checks user.permissions object.
 */
export function usePermissions() {
  const { user } = useAuth();

  const hasPermission = (menuKey, perm = 'can_view') => {
    if (!user) return false;

    // Super Admin
    if (user.is_super_admin) {
      return menuKey.startsWith('sa_') || menuKey === 'sa_dashboard';
    }

    // Company users cannot access SA menus
    if (menuKey.startsWith('sa_')) return false;

    // role_level 2 (Admin) gets full access to company menus
    if (user.role_level === 2) return true;

    // role_level 3: check permissions object
    const menuPerms = user.permissions?.[menuKey];
    if (!menuPerms) return false;
    return Boolean(menuPerms[perm]);
  };

  return { hasPermission };
}

export default usePermissions;
