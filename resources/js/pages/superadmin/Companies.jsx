import React, { useState, useEffect } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { saService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';

const BASE_URL = window.location.origin;

const STATUS_COLOR = {
  active:    'success',
  trial:     'info',
  suspended: 'danger',
  inactive:  'secondary',
  pending:   'warning',
};

export default function Companies() {
  const queryClient = useQueryClient();

  const [search,         setSearch]         = useState('');
  const [inactivateId,   setInactivateId]   = useState(null);
  const [inactivateName, setInactivateName] = useState('');
  const [reason,         setReason]         = useState('');
  const [reasonError,    setReasonError]    = useState('');

  // Slug edit modal
  const [slugModal,      setSlugModal]      = useState(null); // { id, name, slug }
  const [slugInput,      setSlugInput]      = useState('');
  const [slugError,      setSlugError]      = useState('');

  // Extend trial modal
  const [trialModal,     setTrialModal]     = useState(null); // { id, name, trial_ends_at }
  const [trialDate,      setTrialDate]      = useState('');
  const [trialError,     setTrialError]     = useState('');

  const { data, isLoading, isError } = useQuery({
    queryKey: ['sa-companies', search],
    queryFn:  () => saService.getCompanies({ search }),
    keepPreviousData: true,
  });

  const statusMutation = useMutation({
    mutationFn: ({ id, payload }) => saService.updateCompanyStatus(id, payload),
    onSuccess: (_, vars) => {
      const action = vars.payload.status;
      toast.success(
        action === 'suspended' ? 'Company suspended'  :
        action === 'trial'     ? 'Company set to trial' : 'Company activated'
      );
      queryClient.invalidateQueries({ queryKey: ['sa-companies'] });
      setInactivateId(null);
      setReason('');
    },
    onError: (err) => toast.error(err.userMessage || 'Action failed'),
  });

  const handleInactivate = () => {
    if (reason.trim().length < 10) {
      setReasonError('Reason must be at least 10 characters.');
      return;
    }
    setReasonError('');
    statusMutation.mutate({ id: inactivateId, payload: { status: 'suspended', reason } });
  };

  const handleRestore = (id, newStatus) => {
    statusMutation.mutate({ id, payload: { status: newStatus } });
  };

  const slugMutation = useMutation({
    mutationFn: ({ id, slug }) => saService.updateCompany(id, { slug }),
    onSuccess: () => {
      toast.success('Login URL updated.');
      queryClient.invalidateQueries({ queryKey: ['sa-companies'] });
      setSlugModal(null);
    },
    onError: (err) => {
      const msg = err.response?.data?.errors?.slug?.[0] || err.userMessage || 'Failed to update slug';
      setSlugError(msg);
    },
  });

  const trialMutation = useMutation({
    mutationFn: ({ id, trial_end }) => saService.updateCompany(id, { trial_end }),
    onSuccess: () => {
      toast.success('Trial period extended.');
      queryClient.invalidateQueries({ queryKey: ['sa-companies'] });
      setTrialModal(null);
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to extend trial'),
  });

  const openTrialModal = (c) => {
    const defaultDate = new Date();
    defaultDate.setDate(defaultDate.getDate() + 14);
    setTrialModal({ id: c.id, name: c.company_name || c.name });
    setTrialDate(defaultDate.toISOString().substring(0, 10));
    setTrialError('');
  };

  const handleTrialSave = () => {
    if (!trialDate) { setTrialError('Please select a date.'); return; }
    if (trialDate <= new Date().toISOString().substring(0, 10)) {
      setTrialError('Trial end date must be in the future.');
      return;
    }
    setTrialError('');
    trialMutation.mutate({ id: trialModal.id, trial_end: trialDate });
  };

  const openSlugModal = (c) => {
    setSlugModal({ id: c.id, name: c.company_name || c.name });
    setSlugInput(c.slug || '');
    setSlugError('');
  };

  const handleSlugSave = () => {
    const val = slugInput.trim();
    if (!val) { setSlugError('Slug is required.'); return; }
    if (!/^[a-z0-9-]+$/.test(val)) { setSlugError('Only lowercase letters, numbers, and hyphens allowed.'); return; }
    setSlugError('');
    slugMutation.mutate({ id: slugModal.id, slug: val });
  };

  const copyLoginUrl = (slug) => {
    navigator.clipboard.writeText(`${BASE_URL}/${slug}/login`);
    toast.success('Login URL copied!');
  };

  const companies = data?.data || data?.companies || [];

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-building me-2 text-primary" />
          Companies
        </h1>
      </div>

      {/* Search */}
      <div className="filter-bar mb-3">
        <div className="row g-2 align-items-end">
          <div className="col-md-4">
            <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>Search</label>
            <input
              type="text"
              className="form-control form-control-sm"
              placeholder="Company name, email…"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          <div className="col-auto">
            <button className="btn btn-outline-secondary btn-sm" onClick={() => setSearch('')}>
              <i className="bi bi-x-lg me-1" />Clear
            </button>
          </div>
        </div>
      </div>

      <div className="content-card">
        {isLoading ? (
          <LoadingSpinner />
        ) : isError ? (
          <div className="alert alert-danger m-3">Failed to load companies.</div>
        ) : (
          <div className="table-responsive">
            <table className="table table-hover mb-0" style={{ fontSize: '0.85rem' }}>
              <thead className="table-light">
                <tr>
                  <th>Company</th>
                  <th>Login URL</th>
                  <th>Email</th>
                  <th>Status</th>
                  <th>Tier</th>
                  <th>Trial End</th>
                  <th>Days Left</th>
                  <th>Users</th>
                  <th>Suspension Reason</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {companies.length === 0 ? (
                  <tr>
                    <td colSpan={10} className="text-center text-muted py-5">
                      <i className="bi bi-building fs-3 d-block mb-2" />
                      No companies found
                    </td>
                  </tr>
                ) : (
                  companies.map((c) => (
                    <tr key={c.id}>
                      <td className="fw-semibold">{c.company_name || c.name}</td>
                      <td>
                        {c.slug ? (
                          <div className="d-flex align-items-center gap-1">
                            <code style={{ fontSize: '0.78rem' }}>/{c.slug}/login</code>
                            <button
                              className="btn btn-link btn-sm p-0 text-muted"
                              title="Copy login URL"
                              onClick={() => copyLoginUrl(c.slug)}
                            >
                              <i className="bi bi-copy" style={{ fontSize: '0.75rem' }} />
                            </button>
                            <button
                              className="btn btn-link btn-sm p-0 text-muted"
                              title="Edit login URL"
                              onClick={() => openSlugModal(c)}
                            >
                              <i className="bi bi-pencil" style={{ fontSize: '0.75rem' }} />
                            </button>
                          </div>
                        ) : (
                          <button
                            className="btn btn-link btn-sm p-0 text-muted"
                            onClick={() => openSlugModal(c)}
                          >
                            <i className="bi bi-plus-circle me-1" style={{ fontSize: '0.75rem' }} />
                            Set URL
                          </button>
                        )}
                      </td>
                      <td>
                        <a href={`mailto:${c.email}`} className="text-decoration-none">
                          {c.email}
                        </a>
                      </td>
                      <td>
                        <span className={`badge text-bg-${STATUS_COLOR[c.status] || 'secondary'}`}>
                          {c.status}
                        </span>
                      </td>
                      <td>{c.tier_name || c.pricing_tier?.name || '—'}</td>
                      <td>{c.trial_ends_at ? new Date(c.trial_ends_at).toLocaleDateString() : '—'}</td>
                      <td>
                        {c.days_left != null ? (
                          <span className={`badge text-bg-${c.days_left <= 5 ? 'danger' : c.days_left <= 14 ? 'warning' : 'success'}`}>
                            {c.days_left}d
                          </span>
                        ) : '—'}
                      </td>
                      <td>
                        <span className="badge text-bg-light text-dark border">
                          {c.users_count ?? c.user_count ?? 0}
                        </span>
                      </td>
                      <td style={{ maxWidth: 180, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                        {c.suspension_reason || '—'}
                      </td>
                      <td>
                        <div className="d-flex gap-1 flex-wrap">
                          {/* Extend Trial button */}
                          {c.status === 'trial' && (
                            <button
                              className="btn btn-xs btn-outline-info"
                              style={{ padding: '2px 8px', fontSize: '0.75rem', whiteSpace: 'nowrap' }}
                              onClick={() => openTrialModal(c)}
                            >
                              <i className="bi bi-calendar-plus me-1" />Extend Trial
                            </button>
                          )}

                          {/* Suspend button */}
                          {c.status !== 'suspended' && c.status !== 'inactive' && (
                            <button
                              className="btn btn-xs btn-outline-danger"
                              style={{ padding: '2px 8px', fontSize: '0.75rem', whiteSpace: 'nowrap' }}
                              onClick={() => {
                                setInactivateId(c.id);
                                setInactivateName(c.company_name || c.name);
                                setReason('');
                                setReasonError('');
                              }}
                            >
                              <i className="bi bi-slash-circle me-1" />Suspend
                            </button>
                          )}

                          {/* Restore dropdown */}
                          {(c.status === 'suspended' || c.status === 'inactive') && (
                            <div className="dropdown">
                              <button
                                className="btn btn-xs btn-outline-success dropdown-toggle"
                                style={{ padding: '2px 8px', fontSize: '0.75rem' }}
                                data-bs-toggle="dropdown"
                                disabled={statusMutation.isPending}
                              >
                                Restore
                              </button>
                              <ul className="dropdown-menu dropdown-menu-end">
                                <li>
                                  <button
                                    className="dropdown-item"
                                    onClick={() => handleRestore(c.id, 'trial')}
                                  >
                                    <i className="bi bi-gift me-2 text-info" />
                                    Set Trial
                                  </button>
                                </li>
                                <li>
                                  <button
                                    className="dropdown-item"
                                    onClick={() => handleRestore(c.id, 'active')}
                                  >
                                    <i className="bi bi-check-circle me-2 text-success" />
                                    Activate
                                  </button>
                                </li>
                              </ul>
                            </div>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Extend Trial Modal */}
      {trialModal && (
        <>
          <div
            className="modal-backdrop fade show"
            style={{ zIndex: 1050 }}
            onClick={() => !trialMutation.isPending && setTrialModal(null)}
          />
          <div className="modal fade show d-block" style={{ zIndex: 1055 }} tabIndex="-1">
            <div className="modal-dialog modal-dialog-centered">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title">
                    <i className="bi bi-calendar-plus text-info me-2" />
                    Extend Trial — {trialModal.name}
                  </h5>
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setTrialModal(null)}
                    disabled={trialMutation.isPending}
                  />
                </div>
                <div className="modal-body">
                  <label className="form-label fw-semibold">New Trial End Date</label>
                  <input
                    type="date"
                    className={`form-control ${trialError ? 'is-invalid' : ''}`}
                    value={trialDate}
                    min={new Date().toISOString().substring(0, 10)}
                    onChange={(e) => { setTrialDate(e.target.value); setTrialError(''); }}
                    autoFocus
                  />
                  {trialError && <div className="invalid-feedback">{trialError}</div>}
                  <small className="text-muted mt-2 d-block">
                    The company's trial access will be extended to this date.
                  </small>
                </div>
                <div className="modal-footer">
                  <button
                    type="button"
                    className="btn btn-secondary"
                    onClick={() => setTrialModal(null)}
                    disabled={trialMutation.isPending}
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    className="btn btn-info text-white"
                    onClick={handleTrialSave}
                    disabled={trialMutation.isPending || !trialDate}
                  >
                    {trialMutation.isPending ? (
                      <><span className="spinner-border spinner-border-sm me-2" />Saving…</>
                    ) : (
                      <><i className="bi bi-calendar-check me-2" />Extend Trial</>
                    )}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </>
      )}

      {/* Slug Edit Modal */}
      {slugModal && (
        <>
          <div
            className="modal-backdrop fade show"
            style={{ zIndex: 1050 }}
            onClick={() => !slugMutation.isPending && setSlugModal(null)}
          />
          <div className="modal fade show d-block" style={{ zIndex: 1055 }} tabIndex="-1">
            <div className="modal-dialog modal-dialog-centered">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title">
                    <i className="bi bi-link-45deg text-primary me-2" />
                    Edit Login URL — {slugModal.name}
                  </h5>
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setSlugModal(null)}
                    disabled={slugMutation.isPending}
                  />
                </div>
                <div className="modal-body">
                  <label className="form-label fw-semibold">Company Slug</label>
                  <div className="input-group mb-1">
                    <span className="input-group-text text-muted" style={{ fontSize: '0.85rem' }}>
                      {BASE_URL}/
                    </span>
                    <input
                      type="text"
                      className={`form-control ${slugError ? 'is-invalid' : ''}`}
                      value={slugInput}
                      onChange={(e) => {
                        setSlugInput(e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''));
                        setSlugError('');
                      }}
                      placeholder="company-name"
                      autoFocus
                    />
                    <span className="input-group-text text-muted" style={{ fontSize: '0.85rem' }}>
                      /login
                    </span>
                    {slugError && <div className="invalid-feedback">{slugError}</div>}
                  </div>
                  <small className="text-muted">
                    Lowercase letters, numbers, and hyphens only. Share this URL with your team as their login link.
                  </small>
                  {slugInput && !slugError && (
                    <div className="mt-3 p-2 bg-light rounded d-flex align-items-center gap-2" style={{ fontSize: '0.82rem' }}>
                      <i className="bi bi-link text-primary" />
                      <span className="text-break">{BASE_URL}/{slugInput}/login</span>
                    </div>
                  )}
                </div>
                <div className="modal-footer">
                  <button
                    type="button"
                    className="btn btn-secondary"
                    onClick={() => setSlugModal(null)}
                    disabled={slugMutation.isPending}
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    className="btn btn-primary"
                    onClick={handleSlugSave}
                    disabled={slugMutation.isPending || !slugInput.trim()}
                  >
                    {slugMutation.isPending ? (
                      <><span className="spinner-border spinner-border-sm me-2" />Saving…</>
                    ) : (
                      <><i className="bi bi-check-lg me-2" />Save</>
                    )}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </>
      )}

      {/* Inactivate Modal */}
      {inactivateId && (
        <>
          <div
            className="modal-backdrop fade show"
            style={{ zIndex: 1050 }}
            onClick={() => !statusMutation.isPending && setInactivateId(null)}
          />
          <div className="modal fade show d-block" style={{ zIndex: 1055 }} tabIndex="-1">
            <div className="modal-dialog modal-dialog-centered">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title">
                    <i className="bi bi-slash-circle text-danger me-2" />
                    Suspend Company
                  </h5>
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setInactivateId(null)}
                    disabled={statusMutation.isPending}
                  />
                </div>
                <div className="modal-body">
                  <p>
                    You are about to suspend <strong>{inactivateName}</strong>. All users in this
                    company will lose access until restored.
                  </p>
                  <div>
                    <label className="form-label fw-semibold">
                      Suspension Reason <span className="text-danger">*</span>
                    </label>
                    <textarea
                      className={`form-control ${reasonError ? 'is-invalid' : ''}`}
                      value={reason}
                      onChange={(e) => { setReason(e.target.value); setReasonError(''); }}
                      rows={3}
                      placeholder="Provide a reason for suspension (min 10 characters)…"
                      autoFocus
                    />
                    {reasonError && (
                      <div className="invalid-feedback">{reasonError}</div>
                    )}
                  </div>
                </div>
                <div className="modal-footer">
                  <button
                    type="button"
                    className="btn btn-secondary"
                    onClick={() => setInactivateId(null)}
                    disabled={statusMutation.isPending}
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    className="btn btn-danger"
                    onClick={handleInactivate}
                    disabled={statusMutation.isPending}
                  >
                    {statusMutation.isPending ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" />
                        Suspending…
                      </>
                    ) : (
                      <>
                        <i className="bi bi-slash-circle me-2" />
                        Suspend Company
                      </>
                    )}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </>
      )}
    </div>
  );
}
