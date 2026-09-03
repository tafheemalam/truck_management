import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { authService } from '../../api/client';
import CargoBrandLogo from '../../components/common/CargoBrandLogo';

export default function ForgotPassword() {
  const [email,   setEmail]   = useState('');
  const [loading, setLoading] = useState(false);
  const [sent,    setSent]    = useState(false);
  const [error,   setError]   = useState('');

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    if (!email) { setError('Please enter your email address.'); return; }
    setLoading(true);
    try {
      await authService.forgotPassword({ email });
      setSent(true);
    } catch {
      // Still show success — prevents email enumeration
      setSent(true);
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

        {sent ? (
          <div className="text-center">
            <div style={{ fontSize: '3rem', marginBottom: '1rem' }}>
              <i className="bi bi-envelope-check text-success" />
            </div>
            <h5 className="fw-semibold mb-2">Check your email</h5>
            <p className="text-muted" style={{ fontSize: '0.9rem' }}>
              If <strong>{email}</strong> is registered, you'll receive a password reset link shortly. It expires in 60 minutes.
            </p>
            <p className="text-muted" style={{ fontSize: '0.85rem' }}>
              Didn't receive it? Check your spam folder or{' '}
              <button
                className="btn btn-link p-0"
                style={{ fontSize: '0.85rem' }}
                onClick={() => { setSent(false); }}
              >
                try again
              </button>.
            </p>
            <Link to="/login" className="btn btn-primary w-100 mt-2">
              <i className="bi bi-arrow-left me-2" />
              Back to Sign In
            </Link>
          </div>
        ) : (
          <>
            <p className="text-muted mb-4" style={{ fontSize: '0.9rem' }}>
              Enter your email address and we'll send you a link to reset your password.
            </p>

            {error && (
              <div className="alert alert-danger d-flex align-items-center gap-2" role="alert">
                <i className="bi bi-exclamation-triangle-fill flex-shrink-0" />
                <span>{error}</span>
              </div>
            )}

            <form onSubmit={handleSubmit} noValidate>
              <div className="mb-4">
                <label htmlFor="email" className="form-label fw-semibold">Email Address</label>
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

              <button
                type="submit"
                className="btn btn-primary w-100 py-2 fw-semibold"
                disabled={loading}
              >
                {loading ? (
                  <><span className="spinner-border spinner-border-sm me-2" />Sending…</>
                ) : (
                  <><i className="bi bi-send me-2" />Send Reset Link</>
                )}
              </button>
            </form>

            <hr className="my-4" />

            <p className="text-center text-muted mb-0" style={{ fontSize: '0.875rem' }}>
              <Link to="/login" className="fw-semibold">
                <i className="bi bi-arrow-left me-1" />Back to Sign In
              </Link>
            </p>
          </>
        )}
      </div>
    </div>
  );
}
