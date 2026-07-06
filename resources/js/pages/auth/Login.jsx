import React, { useState } from 'react';
import { Link, useNavigate, useLocation } from 'react-router-dom';
import toast from 'react-hot-toast';
import { useAuth } from '../../contexts/AuthContext';

export default function Login() {
  const { login, user } = useAuth();
  const navigate        = useNavigate();
  const location        = useLocation();

  const [email,      setEmail]      = useState('');
  const [password,   setPassword]   = useState('');
  const [loading,    setLoading]    = useState(false);
  const [error,      setError]      = useState('');
  const [errorCode,  setErrorCode]  = useState('');
  const [showPass,   setShowPass]   = useState(false);

  // Redirect if already logged in
  React.useEffect(() => {
    if (user) {
      navigate(user.is_super_admin ? '/sa/dashboard' : '/dashboard', { replace: true });
    }
  }, [user, navigate]);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    setErrorCode('');
    if (!email || !password) {
      setError('Please enter your email and password.');
      return;
    }
    setLoading(true);
    try {
      const userData = await login({ email, password });
      toast.success(`Welcome back, ${userData.full_name}!`);
      const from = location.state?.from?.pathname;
      if (from) {
        navigate(from, { replace: true });
      } else {
        navigate(userData.is_super_admin ? '/sa/dashboard' : '/dashboard', { replace: true });
      }
    } catch (err) {
      const code = err.response?.data?.error || '';
      const msg  = err.userMessage || err.message || 'Login failed. Please try again.';
      setErrorCode(code);
      setError(msg);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="auth-page">
      <div className="auth-card">
        <div className="auth-logo">
          <i className="bi bi-truck-front-fill" />
        </div>
        <h2>TruckTracker</h2>

        {error && errorCode === 'SIGNUP_PENDING' && (
          <div className="alert alert-info d-flex gap-2 align-items-start" role="alert">
            <i className="bi bi-hourglass-split flex-shrink-0 mt-1" />
            <div>
              <div className="fw-semibold mb-1">Request Pending Approval</div>
              <small>{error}</small>
            </div>
          </div>
        )}

        {error && errorCode === 'SIGNUP_REJECTED' && (
          <div className="alert alert-warning d-flex gap-2 align-items-start" role="alert">
            <i className="bi bi-slash-circle flex-shrink-0 mt-1" />
            <div>
              <div className="fw-semibold mb-1">Access Not Approved</div>
              <small>{error}</small>
            </div>
          </div>
        )}

        {error && !errorCode && (
          <div className="alert alert-danger d-flex align-items-center gap-2" role="alert">
            <i className="bi bi-exclamation-triangle-fill flex-shrink-0" />
            <span>{error}</span>
          </div>
        )}

        <form onSubmit={handleSubmit} noValidate>
          <div className="mb-3">
            <label htmlFor="email" className="form-label fw-semibold">
              Email Address
            </label>
            <div className="input-group">
              <span className="input-group-text bg-light">
                <i className="bi bi-envelope text-muted" />
              </span>
              <input
                id="email"
                type="email"
                className="form-control"
                placeholder="you@company.com"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                autoComplete="email"
                autoFocus
                required
                disabled={loading}
              />
            </div>
          </div>

          <div className="mb-4">
            <label htmlFor="password" className="form-label fw-semibold">
              Password
            </label>
            <div className="input-group">
              <span className="input-group-text bg-light">
                <i className="bi bi-lock text-muted" />
              </span>
              <input
                id="password"
                type={showPass ? 'text' : 'password'}
                className="form-control"
                placeholder="Your password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                autoComplete="current-password"
                required
                disabled={loading}
              />
              <button
                type="button"
                className="btn btn-outline-secondary"
                onClick={() => setShowPass((v) => !v)}
                tabIndex={-1}
              >
                <i className={`bi ${showPass ? 'bi-eye-slash' : 'bi-eye'}`} />
              </button>
            </div>
          </div>

          <button
            type="submit"
            className="btn btn-primary w-100 py-2 fw-semibold"
            disabled={loading}
          >
            {loading ? (
              <>
                <span className="spinner-border spinner-border-sm me-2" role="status" />
                Signing in…
              </>
            ) : (
              <>
                <i className="bi bi-box-arrow-in-right me-2" />
                Sign In
              </>
            )}
          </button>
        </form>

        <hr className="my-4" />

        <p className="text-center text-muted mb-0" style={{ fontSize: '0.875rem' }}>
          Don't have an account?{' '}
          <Link to="/register" className="fw-semibold">
            Request access
          </Link>
        </p>
      </div>
    </div>
  );
}
