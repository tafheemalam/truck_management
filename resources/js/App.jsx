import React from 'react';
import { Routes, Route, Navigate, useLocation } from 'react-router-dom';
import { useAuth } from './contexts/AuthContext';
import Layout from './components/Layout/Layout';
import LoadingSpinner from './components/common/LoadingSpinner';

// Auth pages
import Login          from './pages/auth/Login';
import Register       from './pages/auth/Register';
import ForgotPassword from './pages/auth/ForgotPassword';
import ResetPassword  from './pages/auth/ResetPassword';

// Company user pages
import Dashboard        from './pages/Dashboard';
import ShipmentList     from './pages/shipments/ShipmentList';
import ShipmentForm     from './pages/shipments/ShipmentForm';
import ShipmentView     from './pages/shipments/ShipmentView';
import UserList         from './pages/users/UserList';
import UserForm         from './pages/users/UserForm';
import RoleList         from './pages/roles/RoleList';
import RolePermissions  from './pages/roles/RolePermissions';
import Reports          from './pages/reports/Reports';
import MessageBoard     from './pages/MessageBoard';

// Super Admin pages
import SaDashboard  from './pages/superadmin/SaDashboard';
import Companies    from './pages/superadmin/Companies';
import Signups      from './pages/superadmin/Signups';
import PricingTiers from './pages/superadmin/PricingTiers';
import Discounts    from './pages/superadmin/Discounts';
import Security     from './pages/superadmin/Security';

// ── Route guards ───────────────────────────────────────────────

/**
 * ProtectedRoute — redirects unauthenticated users to /login,
 * preserving the intended destination in location state.
 */
function ProtectedRoute({ children }) {
  const { isAuthenticated, isLoading } = useAuth();
  const location = useLocation();
  if (isLoading) return <LoadingSpinner fullPage />;
  if (!isAuthenticated) {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }
  return children;
}

/**
 * PublicRoute — redirects already-logged-in users to their dashboard.
 */
function PublicRoute({ children }) {
  const { isAuthenticated, isLoading, user } = useAuth();
  if (isLoading) return <LoadingSpinner fullPage />;
  if (isAuthenticated) {
    return <Navigate to={user?.is_super_admin ? '/sa/dashboard' : '/dashboard'} replace />;
  }
  return children;
}

/**
 * SARoute — only super admins can access; others go to /dashboard.
 */
function SARoute({ children }) {
  const { user, isLoading } = useAuth();
  if (isLoading) return <LoadingSpinner fullPage />;
  if (!user?.is_super_admin) return <Navigate to="/dashboard" replace />;
  return children;
}

/**
 * CompanyRoute — blocks super admins; enforces role level and can_view permission.
 */
function CompanyRoute({ children, minLevel = 3, menuKey = null }) {
  const { user, isLoading, hasPermission } = useAuth();
  if (isLoading) return <LoadingSpinner fullPage />;
  if (!user) return <Navigate to="/login" replace />;
  if (user.is_super_admin) return <Navigate to="/sa/dashboard" replace />;
  if (user.role_level > minLevel) return <Navigate to="/dashboard" replace />;
  if (menuKey && !hasPermission(menuKey)) return <Navigate to="/dashboard" replace />;
  return children;
}

/**
 * RootRedirect — redirects / based on authenticated user's role.
 * Company users do a full-page redirect so the browser URL includes the slug
 * and BrowserRouter picks up the correct basename on the next load.
 */
function RootRedirect() {
  const { user, isAuthenticated, isLoading, companySlug } = useAuth();
  if (isLoading) return <LoadingSpinner fullPage />;
  if (!isAuthenticated) return <Navigate to="/login" replace />;
  if (user?.is_super_admin) return <Navigate to="/sa/dashboard" replace />;
  const slug = companySlug || user?.company_slug;
  if (slug) {
    window.location.replace(`/${slug}/dashboard`);
    return <LoadingSpinner fullPage />;
  }
  return <Navigate to="/dashboard" replace />;
}

export default function App() {
  return (
    <Routes>
      {/* Root redirect */}
      <Route path="/" element={<RootRedirect />} />

      {/* Public routes — redirect to dashboard if already logged in */}
      <Route path="/login"           element={<PublicRoute><Login /></PublicRoute>} />
      <Route path="/register"        element={<PublicRoute><Register /></PublicRoute>} />
      <Route path="/forgot-password" element={<PublicRoute><ForgotPassword /></PublicRoute>} />
      <Route path="/reset-password"  element={<PublicRoute><ResetPassword /></PublicRoute>} />

      {/* Protected routes inside Layout shell */}
      <Route element={<ProtectedRoute><Layout /></ProtectedRoute>}>

        {/* Company user routes */}
        <Route path="/dashboard"             element={<CompanyRoute menuKey="dashboard"><Dashboard /></CompanyRoute>} />
        <Route path="/shipments"             element={<CompanyRoute menuKey="shipments"><ShipmentList /></CompanyRoute>} />
        <Route path="/shipments/new"         element={<CompanyRoute menuKey="shipments"><ShipmentForm /></CompanyRoute>} />
        <Route path="/shipments/:id"         element={<CompanyRoute menuKey="shipments"><ShipmentView /></CompanyRoute>} />
        <Route path="/shipments/:id/edit"    element={<CompanyRoute menuKey="shipments"><ShipmentForm /></CompanyRoute>} />
        <Route path="/users"                 element={<CompanyRoute minLevel={2} menuKey="users"><UserList /></CompanyRoute>} />
        <Route path="/users/new"             element={<CompanyRoute minLevel={2} menuKey="users"><UserForm /></CompanyRoute>} />
        <Route path="/users/:id/edit"        element={<CompanyRoute minLevel={2} menuKey="users"><UserForm /></CompanyRoute>} />
        <Route path="/roles"                 element={<CompanyRoute minLevel={2} menuKey="roles"><RoleList /></CompanyRoute>} />
        <Route path="/roles/:id/permissions" element={<CompanyRoute minLevel={2} menuKey="roles"><RolePermissions /></CompanyRoute>} />
        <Route path="/reports"               element={<CompanyRoute menuKey="reports"><Reports /></CompanyRoute>} />
        <Route path="/message-board"         element={<CompanyRoute><MessageBoard /></CompanyRoute>} />

        {/* Super Admin routes */}
        <Route path="/sa/dashboard"    element={<SARoute><SaDashboard /></SARoute>} />
        <Route path="/sa/signups"      element={<SARoute><Signups /></SARoute>} />
        <Route path="/sa/companies"    element={<SARoute><Companies /></SARoute>} />
        <Route path="/sa/pricing-tiers" element={<SARoute><PricingTiers /></SARoute>} />
        <Route path="/sa/discounts"    element={<SARoute><Discounts /></SARoute>} />
        <Route path="/sa/security"     element={<SARoute><Security /></SARoute>} />
      </Route>

      {/* Catch-all — redirect unknown paths to root */}
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
