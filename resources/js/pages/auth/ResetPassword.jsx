import React, { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import toast from 'react-hot-toast';
import { authService } from '../../api/client';
import CargoBrandLogo from '../../components/common/CargoBrandLogo';

function checkPassword(pwd) {
  return {
    length:  pwd.length >= 8,
    upper:   /[A-Z]/.test(pwd),
    special: /[^A-Za-z0-9]/.test(pwd),
  };
}

function strengthLevel(checks) {
  const met = Object.values(checks).filter(Boolean).length;
  if (met <= 1) return { score: 33, label: 'Weak',   color: 'danger'  };
  if (met === 2) return { score: 66, label: 'Fair',   color: 'warning' };
  return              { score: 100, label: 'Strong', color: 'success' };
}

export default function ResetPassword() {
  const navigate        = useNavigate();
  const [searchParams]  = useSearchParams();
  const token           = searchParams.get('token') || '';
  const email           = searchParams.get('email') || '';

  const [password,        setPassword]        = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [showPass,        setShowPass]        = useState(false);
  const [showConfirm,     setShowConfirm]     = useState(false);
  const [loading,         setLoading]         = useState(false);
  const [error,           setError]           = useState('');

  const pwdChecks       = checkPassword(password);
  const strength        = password.length > 0 ? strengthLevel(pwdChecks) : null;
  const confirmMismatch = confirmPassword.length > 0 && password !== confirmPassword;
  const allPoliciesMet  = pwdChecks.length && pwdChecks.upper && pwdChecks.special;

  if (!token || !email) {
    return (
      <div className="auth-page">
        <div className="auth-card text-center">
          <div style={{ fontSize: '3rem', marginBottom: '1rem' }}>
            <i className="bi bi-exclamation-triangle text-warning" />
          </div>
          <h5 className="fw-semibold mb-2">Invalid Reset Link</h5>
          <p className="text-muted" style={{ fontSize: '0.9rem' }}>
            This password reset link is missing required information. Please request a new one.
          </p>
          <Link to="/forgot-password" className="btn btn-primary w-100 mt-2">Request New Link</Link>
        </div>
      </div>
    );
  }

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');

    if (!allPoliciesMet) {
      setError('Password does not meet the requirements below.');
      return;
    }
    if (password !== confirmPassword) {
      setError('Passwords do not match.');
      return;
    }

    setLoading(true);
    try {
      await authService.resetPassword({ email, token, password });
      toast.success('Password reset successfully!');
      navigate('/login', { replace: true });
    } catch (err) {
      const code = err.response?.data?.error;
      if (code === 'TOKEN_EXPIRED') {
        setError('This reset link has expired. Please request a new one.');
      } else {
        setError(err.response?.data?.message || 'Failed to reset password. Please try again.');
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="auth-page">
      <div className="auth-card">
        <div className="auth-logo d-flex justify-content-center">
          <CargoBrandLogo size="lg" theme="light" />
        </div>
        <p className="text-muted mb-4" style={{ fontSize: '0.9rem' }}>
          Set a new password for <strong>{email}</strong>.
        </p>

        {error && (
          <div className="alert alert-danger d-flex align-items-center gap-2" role="alert">
            <i className="bi bi-exclamation-triangle-fill flex-shrink-0" />
            <span>{error}</span>
          </div>
        )}

        <form onSubmit={handleSubmit} noValidate>
          {/* New password */}
          <div className="mb-3">
            <label className="form-label fw-semibold">
              New Password <span className="text-danger">*</span>
            </label>
            <div className="input-group">
              <span className="input-group-text bg-light">
                <i className="bi bi-lock text-muted" />
              </span>
              <input
                type={showPass ? 'text' : 'password'}
                className="form-control"
                placeholder="Set a secure password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                autoComplete="new-password"
                autoFocus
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

            {strength && (
              <div className="mt-2">
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <span style={{ fontSize: '0.75rem' }} className="text-muted">Strength</span>
                  <span style={{ fontSize: '0.75rem' }} className={`fw-semibold text-${strength.color}`}>{strength.label}</span>
                </div>
                <div className="progress" style={{ height: 5 }}>
                  <div
                    className={`progress-bar bg-${strength.color}`}
                    style={{ width: `${strength.score}%`, transition: 'width 0.3s' }}
                  />
                </div>
              </div>
            )}
          </div>

          {/* Policy checklist */}
          {password.length > 0 && (
            <div className="mb-3 d-flex flex-wrap gap-3" style={{ fontSize: '0.8rem' }}>
              <span className={pwdChecks.length ? 'text-success' : 'text-muted'}>
                <i className={`bi ${pwdChecks.length ? 'bi-check-circle-fill' : 'bi-circle'} me-1`} />8+ characters
              </span>
              <span className={pwdChecks.upper ? 'text-success' : 'text-muted'}>
                <i className={`bi ${pwdChecks.upper ? 'bi-check-circle-fill' : 'bi-circle'} me-1`} />1 capital letter
              </span>
              <span className={pwdChecks.special ? 'text-success' : 'text-muted'}>
                <i className={`bi ${pwdChecks.special ? 'bi-check-circle-fill' : 'bi-circle'} me-1`} />1 special character
              </span>
            </div>
          )}

          {/* Confirm password */}
          <div className="mb-4">
            <label className="form-label fw-semibold">
              Confirm Password <span className="text-danger">*</span>
            </label>
            <div className="input-group">
              <span className="input-group-text bg-light">
                <i className="bi bi-lock-fill text-muted" />
              </span>
              <input
                type={showConfirm ? 'text' : 'password'}
                className={`form-control ${confirmMismatch ? 'is-invalid' : confirmPassword.length > 0 && !confirmMismatch ? 'is-valid' : ''}`}
                placeholder="Re-enter password"
                value={confirmPassword}
                onChange={(e) => setConfirmPassword(e.target.value)}
                autoComplete="new-password"
                required
                disabled={loading}
              />
              <button
                type="button"
                className="btn btn-outline-secondary"
                onClick={() => setShowConfirm((v) => !v)}
                tabIndex={-1}
              >
                <i className={`bi ${showConfirm ? 'bi-eye-slash' : 'bi-eye'}`} />
              </button>
              {confirmMismatch && (
                <div className="invalid-feedback">Passwords do not match.</div>
              )}
            </div>
          </div>

          <button
            type="submit"
            className="btn btn-primary w-100 py-2 fw-semibold"
            disabled={loading || !allPoliciesMet || confirmMismatch}
          >
            {loading ? (
              <><span className="spinner-border spinner-border-sm me-2" />Resetting…</>
            ) : (
              <><i className="bi bi-check-circle me-2" />Reset Password</>
            )}
          </button>
        </form>

        <hr className="my-4" />

        <p className="text-center text-muted mb-0" style={{ fontSize: '0.875rem' }}>
          <Link to="/login" className="fw-semibold">
            <i className="bi bi-arrow-left me-1" />Back to Sign In
          </Link>
        </p>
      </div>
    </div>
  );
}
