import React from 'react';
import { NavLink, Link } from 'react-router-dom';
import { useAuth } from '../../contexts/AuthContext';

const SA_MENU = [
  { to: '/sa/dashboard',     icon: 'bi-speedometer2',   label: 'Dashboard' },
  { to: '/sa/signups',       icon: 'bi-person-check',   label: 'Subscription Requests' },
  { to: '/sa/pricing-tiers', icon: 'bi-box-seam',       label: 'Packages' },
  { to: '/sa/discounts',     icon: 'bi-tag',            label: 'Discount Tokens' },
  { to: '/sa/companies',     icon: 'bi-building',       label: 'Companies' },
  { to: '/sa/security',      icon: 'bi-shield-lock',    label: 'Security' },
];

const COMPANY_MENU = [
  { to: '/dashboard',     icon: 'bi-speedometer2',   label: 'Dashboard',           menuKey: 'dashboard', minRole: 3 },
  { to: '/shipments',     icon: 'bi-truck',          label: 'Issues',              menuKey: 'shipments', minRole: 3 },
  { to: '/message-board', icon: 'bi-chat-dots',      label: 'Message Board',                             minRole: 3 },
  { to: '/reports',       icon: 'bi-bar-chart-line', label: 'Reports',             menuKey: 'reports',   minRole: 3 },
  { to: '/users',         icon: 'bi-people',         label: 'Users',               menuKey: 'users',     minRole: 2 },
  { to: '/roles',         icon: 'bi-shield-check',   label: 'Roles & Permissions', menuKey: 'roles',     minRole: 2 },
];

export default function Sidebar({ isOpen, onClose }) {
  const { user, hasPermission } = useAuth();
  if (!user) return null;

  const isSA = user.is_super_admin;
  const menu = isSA
    ? SA_MENU
    : COMPANY_MENU.filter((m) =>
        user.role_level <= m.minRole && (!m.menuKey || hasPermission(m.menuKey))
      );

  return (
    <>
      {/* Mobile overlay */}
      <div
        className={`sidebar-overlay ${isOpen ? 'open' : ''}`}
        onClick={onClose}
      />

      <aside className={`sidebar ${isOpen ? 'open' : ''}`}>
        {/* Brand */}
        <div className="sidebar-brand">
          <Link to={isSA ? '/sa/dashboard' : '/dashboard'} onClick={onClose}>
            <i className="bi bi-truck-front-fill" style={{ fontSize: '1.4rem' }} />
            <span>Cargo Shipping</span>
          </Link>
        </div>

        {/* Nav */}
        <nav className="sidebar-nav">
          {isSA && (
            <div className="nav-label">Super Admin</div>
          )}

          {menu.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              className={({ isActive }) => `nav-link ${isActive ? 'active' : ''}`}
              onClick={onClose}
            >
              <i className={`bi ${item.icon}`} />
              {item.label}
            </NavLink>
          ))}
        </nav>

        {/* Footer */}
        <div style={{ padding: '1rem', borderTop: '1px solid rgba(255,255,255,0.1)' }}>
          <small style={{ color: 'rgba(255,255,255,0.4)', fontSize: '0.7rem' }}>
            Cargo Booking v1.0
          </small>
        </div>
      </aside>
    </>
  );
}
