import React, { useState, useEffect } from 'react';
import { Link, useNavigate, useLocation } from 'react-router-dom';
import toast from 'react-hot-toast';
import { useAuth } from '../../contexts/AuthContext';
import { authService, publicService } from '../../api/client';
import CargoBrandLogo from '../../components/common/CargoBrandLogo';

const ROOT_PREFIXES = new Set(['sa', 'login', 'register', 'forgot-password', 'reset-password']);

function getSlugFromPath() {
  const first = window.location.pathname.split('/').filter(Boolean)[0] || '';
  return first && !ROOT_PREFIXES.has(first) ? first : null;
}

export default function Login() {
  const { login, completeLogin, user } = useAuth();
  const navigate                        = useNavigate();
  const location                        = useLocation();
  const slug                            = getSlugFromPath();

  const [email,        setEmail]        = useState('');
  const [password,     setPassword]     = useState('');
  const [loading,      setLoading]      = useState(false);
  const [error,        setError]        = useState('');
  const [errorCode,    setErrorCode]    = useState('');
  const [showPass,     setShowPass]     = useState(false);
  const [companyName,  setCompanyName]  = useState('');
  const [slugNotFound, setSlugNotFound] = useState(false);

  // 2FA step state
  const [step,         setStep]         = useState('credentials'); // 'credentials' | '2fa'
  const [pendingToken, setPendingToken] = useState('');
  const [totpCode,     setTotpCode]     = useState('');

  useEffect(() => {
    if (user) {
      navigate(user.is_super_admin ? '/sa/dashboard' : '/dashboard', { replace: true });
    }
  }, [user, navigate]);

  useEffect(() => {
    if (!slug) return;
    publicService.getCompanyBySlug(slug)
      .then((c) => setCompanyName(c.name))
      .catch(() => setSlugNotFound(true));
  }, [slug]);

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
      const result = await login({ email, password });

      if (result?.error === 'REQUIRES_2FA') {
        setPendingToken(result.pending_token);
        setStep('2fa');
        return;
      }

      // Normal login success — result is userData
      toast.success(`Welcome back, ${result.full_name}!`);
      if (result.is_super_admin) {
        navigate('/sa/dashboard', { replace: true });
      } else {
        // Full-page redirect so BrowserRouter picks up the slug basename
        window.location.replace(`/${result.company_slug}/dashboard`);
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

  const handle2FA = async (e) => {
    e.preventDefault();
    if (totpCode.length !== 6) {
      setError('Enter the 6-digit code from your authenticator app.');
      return;
    }
    setLoading(true);
    setError('');
    try {
      const authData = await authService.twoFactorVerify({ code: totpCode }, pendingToken);
      completeLogin(authData.token, authData.user);
      toast.success(`Welcome back, ${authData.user.full_name}!`);
      if (authData.user.is_super_admin) {
        navigate('/sa/dashboard', { replace: true });
      } else {
        window.location.replace(`/${authData.user.company_slug}/dashboard`);
      }
    } catch (err) {
      const code = err.response?.data?.error || '';
      setErrorCode(code);
      setError(err.response?.data?.message || 'Invalid code. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  if (slugNotFound) {
    return (
      <div className="auth-page">
        <div className="auth-card text-center">
          <div className="auth-logo">
            <i className="bi bi-exclamation-triangle text-warning" />
          </div>
          <h2>Company Not Found</h2>
          <p className="text-muted mb-4">
            The link <strong>/{slug}/login</strong> does not match any active company.
          </p>
          <Link to="/login" className="btn btn-primary">
            Go to Login
          </Link>
        </div>
      </div>
    );
  }

  return (
    <div className="auth-page">
      <div className="auth-card">
        <div className="auth-logo d-flex justify-content-center">
          <CargoBrandLogo size="lg" theme="light" />
        </div>
        {companyName && (
          <>
            <h2 className="mt-2">{companyName}</h2>
            <p className="text-muted mb-3" style={{ fontSize: '0.85rem' }}>Sign in to your account</p>
          </>
        )}

        {/* ── 2FA step ─────────────────────────────────────────── */}
        {step === '2fa' ? (
          <>
            <div className="text-center mb-4">
              <div style={{ fontSize: '2.5rem', color: '#0d6efd' }}>
                <i className="bi bi-shield-check" />
              </div>
              <p className="text-muted mt-2" style={{ fontSize: '0.9rem' }}>
                Enter the 6-digit code from your authenticator app.
              </p>
            </div>

            {error && (
              <div className="alert alert-danger d-flex align-items-center gap-2" role="alert">
                <i className="bi bi-exclamation-triangle-fill flex-shrink-0" />
                <span>{error}</span>
              </div>
            )}

            <form onSubmit={handle2FA} noValidate>
              <div className="mb-4">
                <label className="form-label fw-semibold">Authenticator Code</label>
                <input
                  type="text"
                  inputMode="numeric"
                  pattern="[0-9]*"
                  maxLength={6}
                  className="form-control form-control-lg text-center fw-bold"
                  style={{ letterSpacing: '0.5rem', fontSize: '1.5rem' }}
                  placeholder="000000"
                  value={totpCode}
                  onChange={(e) => setTotpCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
                  autoFocus
                  required
                  disabled={loading}
                />
              </div>
              <button
                type="submit"
                className="btn btn-primary w-100 py-2 fw-semibold"
                disabled={loading || totpCode.length !== 6}
              >
                {loading ? (
                  <><span className="spinner-border spinner-border-sm me-2" />Verifying…</>
                ) : (
                  <><i className="bi bi-shield-check me-2" />Verify</>
                )}
              </button>
            </form>

            <hr className="my-3" />
            <button
              className="btn btn-link w-100 text-muted"
              style={{ fontSize: '0.85rem' }}
              onClick={() => { setStep('credentials'); setError(''); setTotpCode(''); }}
            >
              <i className="bi bi-arrow-left me-1" />Back to sign in
            </button>
          </>
        ) : (
          /* ── Credentials step ──────────────────────────────────── */
          <>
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

            {error && errorCode === 'TOO_MANY_ATTEMPTS' && (
              <div className="alert alert-danger d-flex gap-2 align-items-start" role="alert">
                <i className="bi bi-shield-lock-fill flex-shrink-0 mt-1" />
                <div>
                  <div className="fw-semibold mb-1">Account Temporarily Locked</div>
                  <small>{error}</small>
                </div>
              </div>
            )}

            {error && !['SIGNUP_PENDING', 'SIGNUP_REJECTED', 'TOO_MANY_ATTEMPTS'].includes(errorCode) && (
              <div className="alert alert-danger d-flex align-items-center gap-2" role="alert">
                <i className="bi bi-exclamation-triangle-fill flex-shrink-0" />
                <span>{error}</span>
              </div>
            )}

            <form onSubmit={handleSubmit} noValidate>
              <div className="mb-3">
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

              <div className="mb-4">
                <div className="d-flex justify-content-between align-items-center">
                  <label htmlFor="password" className="form-label fw-semibold mb-0">Password</label>
                  <Link to="/forgot-password" style={{ fontSize: '0.8rem' }}>Forgot password?</Link>
                </div>
                <div className="input-group mt-1">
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
                  <><span className="spinner-border spinner-border-sm me-2" role="status" />Signing in…</>
                ) : (
                  <><i className="bi bi-box-arrow-in-right me-2" />Sign In</>
                )}
              </button>
            </form>

            <hr className="my-4" />
            <p className="text-center text-muted mb-0" style={{ fontSize: '0.875rem' }}>
              Don't have an account?{' '}
              <Link to="/register" className="fw-semibold">Request access</Link>
            </p>
          </>
        )}
      </div>
    </div>
  );
}
