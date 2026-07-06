import React, { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { authService } from '../../api/client';
import { useAuth } from '../../contexts/AuthContext';

function checkPassword(pwd) {
  return {
    length:  pwd.length >= 8,
    upper:   /[A-Z]/.test(pwd),
    special: /[^A-Za-z0-9]/.test(pwd),
  };
}

export default function Security() {
  const { user, refreshUser } = useAuth();

  // Setup flow state
  const [setupData,    setSetupData]    = useState(null); // { secret, uri }
  const [enableCode,   setEnableCode]   = useState('');

  // Disable flow state
  const [showDisable,  setShowDisable]  = useState(false);
  const [disableCode,  setDisableCode]  = useState('');
  const [disablePass,  setDisablePass]  = useState('');
  const [showDisPass,  setShowDisPass]  = useState(false);

  const setupMutation = useMutation({
    mutationFn: () => authService.twoFactorSetup(),
    onSuccess: (data) => setSetupData(data),
    onError:   (err) => toast.error(err.response?.data?.message || 'Failed to start setup'),
  });

  const enableMutation = useMutation({
    mutationFn: () => authService.twoFactorEnable({ code: enableCode }),
    onSuccess: async () => {
      toast.success('Two-factor authentication enabled!');
      setSetupData(null);
      setEnableCode('');
      await refreshUser();
    },
    onError: (err) => toast.error(err.response?.data?.message || 'Invalid code'),
  });

  const disableMutation = useMutation({
    mutationFn: () => authService.twoFactorDisable({ code: disableCode, password: disablePass }),
    onSuccess: async () => {
      toast.success('Two-factor authentication disabled.');
      setShowDisable(false);
      setDisableCode('');
      setDisablePass('');
      await refreshUser();
    },
    onError: (err) => toast.error(err.response?.data?.message || 'Failed to disable 2FA'),
  });

  const is2faEnabled = user?.two_factor_enabled;

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-shield-lock me-2 text-primary" />
          Security Settings
        </h1>
      </div>

      <div className="row justify-content-center">
        <div className="col-lg-7">

          {/* 2FA status card */}
          <div className="content-card mb-4">
            <div className="card-header-custom">
              <i className="bi bi-phone" />
              Two-Factor Authentication (2FA)
            </div>
            <div className="p-4">

              <div className="d-flex align-items-center gap-3 mb-4">
                <div style={{ fontSize: '2.5rem' }}>
                  <i className={`bi ${is2faEnabled ? 'bi-shield-check text-success' : 'bi-shield-x text-muted'}`} />
                </div>
                <div>
                  <div className="fw-semibold">
                    {is2faEnabled ? '2FA is enabled' : '2FA is not enabled'}
                  </div>
                  <small className="text-muted">
                    {is2faEnabled
                      ? 'Your account requires a time-based code on every sign-in.'
                      : 'Add an extra layer of protection to your Super Admin account.'}
                  </small>
                </div>
                <div className="ms-auto">
                  <span className={`badge ${is2faEnabled ? 'bg-success' : 'bg-secondary'}`}>
                    {is2faEnabled ? 'Active' : 'Inactive'}
                  </span>
                </div>
              </div>

              {/* ── Enable flow ───────────────────────────────── */}
              {!is2faEnabled && !setupData && (
                <button
                  className="btn btn-primary"
                  onClick={() => setupMutation.mutate()}
                  disabled={setupMutation.isPending}
                >
                  {setupMutation.isPending
                    ? <><span className="spinner-border spinner-border-sm me-2" />Generating…</>
                    : <><i className="bi bi-shield-plus me-2" />Enable 2FA</>
                  }
                </button>
              )}

              {!is2faEnabled && setupData && (
                <div>
                  <hr />
                  <h6 className="fw-semibold mb-3">
                    <i className="bi bi-1-circle me-2 text-primary" />
                    Add to your authenticator app
                  </h6>

                  <p className="text-muted" style={{ fontSize: '0.9rem' }}>
                    Open <strong>Google Authenticator</strong>, <strong>Authy</strong>, or any TOTP app, then add an account using the options below.
                  </p>

                  <div className="bg-light rounded p-3 mb-3">
                    <div className="mb-2" style={{ fontSize: '0.8rem', color: '#666' }}>Option A — click this link on your phone:</div>
                    <a
                      href={setupData.uri}
                      className="btn btn-outline-primary btn-sm"
                      style={{ wordBreak: 'break-all', textAlign: 'left', whiteSpace: 'normal' }}
                    >
                      <i className="bi bi-phone me-1" />Open in authenticator app
                    </a>
                  </div>

                  <div className="bg-light rounded p-3 mb-4">
                    <div className="mb-1" style={{ fontSize: '0.8rem', color: '#666' }}>Option B — enter this key manually:</div>
                    <code
                      className="d-block user-select-all fw-bold"
                      style={{ fontSize: '1.1rem', letterSpacing: '0.15rem', color: '#1a2942' }}
                    >
                      {setupData.secret.match(/.{1,4}/g)?.join(' ')}
                    </code>
                    <div className="text-muted mt-1" style={{ fontSize: '0.75rem' }}>
                      Account: {user?.email} · Type: Time-based (TOTP)
                    </div>
                  </div>

                  <h6 className="fw-semibold mb-3">
                    <i className="bi bi-2-circle me-2 text-primary" />
                    Confirm with a code
                  </h6>
                  <p className="text-muted" style={{ fontSize: '0.9rem' }}>
                    Enter the 6-digit code shown in your app to confirm setup.
                  </p>

                  <div className="d-flex gap-2 align-items-center">
                    <input
                      type="text"
                      inputMode="numeric"
                      pattern="[0-9]*"
                      maxLength={6}
                      className="form-control fw-bold text-center"
                      style={{ maxWidth: 160, letterSpacing: '0.4rem', fontSize: '1.3rem' }}
                      placeholder="000000"
                      value={enableCode}
                      onChange={(e) => setEnableCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
                    />
                    <button
                      className="btn btn-success"
                      onClick={() => enableMutation.mutate()}
                      disabled={enableMutation.isPending || enableCode.length !== 6}
                    >
                      {enableMutation.isPending
                        ? <><span className="spinner-border spinner-border-sm me-2" />Enabling…</>
                        : <><i className="bi bi-check-circle me-2" />Activate 2FA</>
                      }
                    </button>
                    <button
                      className="btn btn-outline-secondary"
                      onClick={() => { setSetupData(null); setEnableCode(''); }}
                    >
                      Cancel
                    </button>
                  </div>
                </div>
              )}

              {/* ── Disable flow ─────────────────────────────── */}
              {is2faEnabled && !showDisable && (
                <button
                  className="btn btn-outline-danger"
                  onClick={() => setShowDisable(true)}
                >
                  <i className="bi bi-shield-x me-2" />Disable 2FA
                </button>
              )}

              {is2faEnabled && showDisable && (
                <div>
                  <hr />
                  <p className="text-muted" style={{ fontSize: '0.9rem' }}>
                    Enter your current password and an authenticator code to disable 2FA.
                  </p>

                  <div className="mb-3">
                    <label className="form-label fw-semibold">Current Password</label>
                    <div className="input-group" style={{ maxWidth: 340 }}>
                      <input
                        type={showDisPass ? 'text' : 'password'}
                        className="form-control"
                        value={disablePass}
                        onChange={(e) => setDisablePass(e.target.value)}
                        placeholder="Your password"
                      />
                      <button
                        type="button"
                        className="btn btn-outline-secondary"
                        onClick={() => setShowDisPass((v) => !v)}
                        tabIndex={-1}
                      >
                        <i className={`bi ${showDisPass ? 'bi-eye-slash' : 'bi-eye'}`} />
                      </button>
                    </div>
                  </div>

                  <div className="mb-3">
                    <label className="form-label fw-semibold">Authenticator Code</label>
                    <input
                      type="text"
                      inputMode="numeric"
                      pattern="[0-9]*"
                      maxLength={6}
                      className="form-control fw-bold text-center"
                      style={{ maxWidth: 160, letterSpacing: '0.4rem', fontSize: '1.3rem' }}
                      placeholder="000000"
                      value={disableCode}
                      onChange={(e) => setDisableCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
                    />
                  </div>

                  <div className="d-flex gap-2">
                    <button
                      className="btn btn-danger"
                      onClick={() => disableMutation.mutate()}
                      disabled={disableMutation.isPending || disableCode.length !== 6 || !disablePass}
                    >
                      {disableMutation.isPending
                        ? <><span className="spinner-border spinner-border-sm me-2" />Disabling…</>
                        : <><i className="bi bi-shield-x me-2" />Disable 2FA</>
                      }
                    </button>
                    <button
                      className="btn btn-outline-secondary"
                      onClick={() => { setShowDisable(false); setDisableCode(''); setDisablePass(''); }}
                    >
                      Cancel
                    </button>
                  </div>
                </div>
              )}
            </div>
          </div>

        </div>
      </div>
    </div>
  );
}
