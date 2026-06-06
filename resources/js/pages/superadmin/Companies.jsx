import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { saService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';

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
                    <td colSpan={9} className="text-center text-muted py-5">
                      <i className="bi bi-building fs-3 d-block mb-2" />
                      No companies found
                    </td>
                  </tr>
                ) : (
                  companies.map((c) => (
                    <tr key={c.id}>
                      <td className="fw-semibold">{c.company_name || c.name}</td>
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
