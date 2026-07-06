import React, { createContext, useContext, useState, useEffect, useCallback, useRef } from 'react';
import { authService } from '../api/client';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser]           = useState(null);
  const [token, setToken]         = useState(() => localStorage.getItem('tt_token'));
  const [isLoading, setIsLoading] = useState(true);

  // On mount: if we have a token, restore the session
  useEffect(() => {
    const storedToken = localStorage.getItem('tt_token');
    if (storedToken) {
      authService
        .getUser()
        .then((userData) => {
          setUser(userData);
        })
        .catch(() => {
          // Token is invalid / expired
          localStorage.removeItem('tt_token');
          setToken(null);
          setUser(null);
        })
        .finally(() => setIsLoading(false));
    } else {
      setIsLoading(false);
    }
  }, []);

  const login = useCallback(async (credentials) => {
    const result = await authService.login(credentials);

    // 2FA required — return as-is so Login.jsx can handle the next step
    if (result.error === 'REQUIRES_2FA') {
      return result;
    }

    // Normal success: { data: { token, user } }
    const { token: newToken, user: userData } = result.data;
    localStorage.setItem('tt_token', newToken);
    setToken(newToken);
    setUser(userData);
    return userData;
  }, []);

  // Called after successful 2FA verification to complete the session
  const completeLogin = useCallback((newToken, userData) => {
    localStorage.setItem('tt_token', newToken);
    setToken(newToken);
    setUser(userData);
  }, []);

  const logout = useCallback(async () => {
    try {
      await authService.logout();
    } catch {
      // Ignore API errors on logout
    }
    localStorage.removeItem('tt_token');
    setToken(null);
    setUser(null);
  }, []);

  const isAuthenticated = Boolean(token && user);

  // Reload user + permissions from the server (call after saving role permissions)
  const refreshUser = useCallback(async () => {
    try {
      const userData = await authService.getUser();
      setUser(userData);
    } catch {
      // Ignore — if it fails the user will see stale data until next login
    }
  }, []);

  // Check if the current user has a specific permission on a menu.
  // Falls back to true when permissions aren't configured (empty object) so
  // users don't get a blank sidebar if their role has no menus set up yet.
  const hasPermission = useCallback((menuKey, action = 'can_view') => {
    if (!user) return false;
    if (user.is_super_admin) return true;
    const perms = user.permissions;
    if (!perms || Object.keys(perms).length === 0) return true; // no permissions configured → show all
    const menu = perms[menuKey];
    if (!menu) return false;
    return Boolean(menu[action]);
  }, [user]);

  const value = {
    user,
    token,
    login,
    completeLogin,
    logout,
    isLoading,
    isAuthenticated,
    setUser,
    refreshUser,
    hasPermission,
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return ctx;
}

export default AuthContext;
