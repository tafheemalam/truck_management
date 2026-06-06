import React from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { useAuth } from '../../contexts/AuthContext';
import { saService } from '../../api/client';

export default function Navbar({ onMenuToggle }) {
  const { user, logout } = useAuth();
  const navigate         = useNavigate();

  // Fetch unseen signup count for SA users
  const { data: unseenData } = useQuery({
    queryKey: ['sa-unseen-count'],
    queryFn:  saService.getUnseenCount,
    enabled:  Boolean(user?.is_super_admin),
    refetchInterval: 60_000, // poll every minute
  });

  const unseenCount = unseenData?.count || 0;

  const handleLogout = async () => {
    try {
      await logout();
      navigate('/login');
      toast.success('Logged out successfully');
    } catch {
      navigate('/login');
    }
  };

  if (!user) return null;

  const dashboardLink = user.is_super_admin ? '/sa/dashboard' : '/dashboard';

  return (
    <nav className="top-navbar">
      {/* Left side */}
      <div className="d-flex align-items-center gap-3">
        {/* Mobile hamburger */}
        <button
          className="btn btn-sm btn-link text-white p-0 d-md-none"
          onClick={onMenuToggle}
          aria-label="Toggle menu"
        >
          <i className="bi bi-list fs-4" />
        </button>

        <Link to={dashboardLink} className="navbar-brand">
          <i className="bi bi-truck-front-fill" />
          TruckTracker
        </Link>

        {user.is_super_admin ? (
          <span className="badge-sa">SUPER ADMIN</span>
        ) : (
          user.company_name && (
            <span className="badge-company">
              <i className="bi bi-building me-1" />
              {user.company_name}
            </span>
          )
        )}
      </div>

      {/* Right side */}
      <div className="d-flex align-items-center gap-3">
        {/* Notification bell — SA only */}
        {user.is_super_admin && (
          <Link to="/sa/signups" className="notification-bell" title="Subscription Requests">
            <i className="bi bi-bell-fill" />
            {unseenCount > 0 && (
              <span className="notification-badge">
                {unseenCount > 99 ? '99+' : unseenCount}
              </span>
            )}
          </Link>
        )}

        {/* User dropdown */}
        <div className="dropdown">
          <button
            className="btn btn-sm btn-link text-white p-0 d-flex align-items-center gap-2 text-decoration-none"
            data-bs-toggle="dropdown"
            aria-expanded="false"
          >
            <div
              style={{
                width: 32,
                height: 32,
                borderRadius: '50%',
                background: 'rgba(255,255,255,0.2)',
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                fontWeight: 700,
                fontSize: '0.8rem',
              }}
            >
              {user.full_name?.charAt(0).toUpperCase() || 'U'}
            </div>
            <span className="d-none d-sm-inline" style={{ fontSize: '0.9rem' }}>
              {user.full_name}
            </span>
            <i className="bi bi-chevron-down" style={{ fontSize: '0.75rem' }} />
          </button>

          <ul className="dropdown-menu dropdown-menu-end shadow">
            <li>
              <span className="dropdown-item-text">
                <small className="text-muted d-block">{user.email}</small>
                <small className="text-muted">
                  Role Level: {user.role_level}
                  {user.is_super_admin ? ' (Super Admin)' : ''}
                </small>
              </span>
            </li>
            <li><hr className="dropdown-divider" /></li>
            <li>
              <button
                className="dropdown-item d-flex align-items-center gap-2 text-danger"
                onClick={handleLogout}
              >
                <i className="bi bi-box-arrow-right" />
                Logout
              </button>
            </li>
          </ul>
        </div>
      </div>
    </nav>
  );
}
