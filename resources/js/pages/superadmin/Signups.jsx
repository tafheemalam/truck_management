import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { saService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';

const TABS = [
  { key: '',                  label: 'All',      filter: {} },
  { key: 'pending',           label: 'Pending',  filter: { status: 'pending' } },
  { key: 'approved',          label: 'Approved', filter: { status: 'approved' } },
  { key: 'rejected',          label: 'Rejected', filter: { status: 'rejected' } },
  { key: 'paid',              label: 'Paid',     filter: { payment_type: 'paid' } },
];

const STATUS_COLOR = {
  pending:         'warning',
  approved_trial:  'info',
  approved_active: 'success',
  rejected:        'danger',
};

const STATUS_LABEL = {
  pending:         'Pending',
  approved_trial:  'Approved (Trial)',
  approved_active: 'Approved (Active)',
  rejected:        'Rejected',
};

export default function Signups() {
  const queryClient = useQueryClient();

  const [activeTab, setActiveTab] = useState('');
  const [modal, setModal]         = useState(null); // { signup, action: 'trial'|'active'|'reject' }
  const [notes, setNotes]         = useState('');

  const activeTabObj = TABS.find((t) => t.key === activeTab) || TABS[0];

  const { data, isLoading, isError } = useQuery({
    queryKey: ['sa-signups', activeTab],
    queryFn:  () => saService.getSignups(activeTabObj.filter),
  });

  // Always-on query for tab badge counts — never changes with active tab
  const { data: allData } = useQuery({
    queryKey: ['sa-signups-all'],
    queryFn:  () => saService.getSignups({}),
  });

  const reviewMutation = useMutation({
    mutationFn: ({ id, payload }) => saService.reviewSignup(id, payload),
    onSuccess: (_, vars) => {
      const action = modal?.action;
      toast.success(
        action === 'reject'
          ? 'Request rejected.'
          : 'Signup approved! Login credentials emailed to the applicant.'
      );
      queryClient.invalidateQueries({ queryKey: ['sa-signups'] });
      queryClient.invalidateQueries({ queryKey: ['sa-signups-all'] });
      queryClient.invalidateQueries({ queryKey: ['sa-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['sa-unseen-count'] });
      setModal(null);
      setNotes('');
    },
    onError: (err) => toast.error(err.userMessage || 'Action failed'),
  });

  const handleReview = () => {
    if (!modal) return;
    const actionMap = { trial: 'approve_trial', active: 'approve_active', reject: 'reject' };
    reviewMutation.mutate({
      id:      modal.signup.id,
      payload: { action: actionMap[modal.action], review_notes: notes },
    });
  };

  const signups    = data?.data || data?.signups || [];
  const allSignups = allData?.data || allData?.signups || [];
  const allCounts  = allData?.counts || {};

  const getTabCount = (tab) => {
    if (tab.key === '') return allSignups.length;
    if (tab.key === 'approved') return allSignups.filter((s) => s.status === 'approved_trial' || s.status === 'approved_active').length;
    if (tab.filter.payment_type) return allSignups.filter((s) => s.payment_type === tab.filter.payment_type).length;
    return allSignups.filter((s) => s.status === tab.key).length;
  };

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-person-check me-2 text-primary" />
          Subscription Requests
        </h1>
      </div>

      {/* Tabs */}
      <div className="content-card mb-3">
        <div className="d-flex border-bottom overflow-auto">
          {TABS.map((tab) => {
            const count = getTabCount(tab);
            return (
              <button
                key={tab.key}
                className={`btn btn-link px-4 py-3 text-decoration-none border-0 rounded-0 fw-semibold ${
                  activeTab === tab.key
                    ? 'border-bottom border-primary border-2 text-primary'
                    : 'text-muted'
                }`}
                style={{ fontSize: '0.9rem', whiteSpace: 'nowrap' }}
                onClick={() => setActiveTab(tab.key)}
              >
                {tab.label}
                <span className={`badge ms-2 text-bg-${tab.key === 'pending' ? 'warning' : 'secondary'}`}>
                  {count}
                </span>
              </button>
            );
          })}
        </div>
      </div>

      {/* Table */}
      <div className="content-card">
        {isLoading ? (
          <LoadingSpinner />
        ) : isError ? (
          <div className="alert alert-danger m-3">Failed to load signups.</div>
        ) : (
          <div className="table-responsive">
            <table className="table table-hover mb-0" style={{ fontSize: '0.85rem' }}>
              <thead className="table-light">
                <tr>
                  <th>Company</th>
                  <th>Contact</th>
                  <th>Email</th>
                  <th>Plan</th>
                  <th>Payment</th>
                  <th>Status</th>
                  <th>Email Sent</th>
                  <th>Submitted</th>
                  <th>Notes</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {signups.length === 0 ? (
                  <tr>
                    <td colSpan={10} className="text-center text-muted py-5">
                      <i className="bi bi-inbox fs-3 d-block mb-2" />
                      No requests found
                    </td>
                  </tr>
                ) : (
                  signups.map((s) => (
                    <tr
                      key={s.id}
                      className={s.status === 'pending' ? 'table-warning' : ''}
                    >
                      <td className="fw-semibold">{s.company_name}</td>
                      <td>{s.contact_name}</td>
                      <td>
                        <a href={`mailto:${s.email}`} className="text-decoration-none">
                          {s.email}
                        </a>
                      </td>
                      <td>{s.plan_name || '—'}</td>
                      <td>
                        <span className={`badge text-bg-${s.payment_type === 'paid' ? 'success' : 'info'}`}>
                          {s.payment_type === 'paid' ? 'Paid' : 'Trial'}
                        </span>
                      </td>
                      <td>
                        <span className={`badge text-bg-${STATUS_COLOR[s.status] || 'secondary'}`}>
                          {STATUS_LABEL[s.status] || s.status}
                        </span>
                      </td>
                      <td>
                        {s.email_sent ? (
                          <i className="bi bi-check-circle-fill text-success" title="Email sent" />
                        ) : (
                          <i className="bi bi-x-circle text-muted" title="No email sent" />
                        )}
                      </td>
                      <td className="text-muted">
                        {s.created_at ? new Date(s.created_at).toLocaleDateString() : '—'}
                      </td>
                      <td style={{ maxWidth: 150, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                        {s.notes || '—'}
                      </td>
                      <td>
                        {s.status === 'pending' && (
                          <div className="d-flex gap-1">
                            <button
                              className="btn btn-xs btn-outline-info"
                              style={{ padding: '2px 8px', fontSize: '0.75rem', whiteSpace: 'nowrap' }}
                              onClick={() => { setModal({ signup: s, action: 'trial' }); setNotes(''); }}
                              title="Approve as Trial"
                            >
                              <i className="bi bi-gift me-1" />Trial
                            </button>
                            <button
                              className="btn btn-xs btn-outline-success"
                              style={{ padding: '2px 8px', fontSize: '0.75rem', whiteSpace: 'nowrap' }}
                              onClick={() => { setModal({ signup: s, action: 'active' }); setNotes(''); }}
                              title="Approve as Active"
                            >
                              <i className="bi bi-check-circle me-1" />Active
                            </button>
                            <button
                              className="btn btn-xs btn-outline-danger"
                              style={{ padding: '2px 8px', fontSize: '0.75rem' }}
                              onClick={() => { setModal({ signup: s, action: 'reject' }); setNotes(''); }}
                              title="Reject"
                            >
                              <i className="bi bi-x-circle" />
                            </button>
                          </div>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Review Modal */}
      {modal && (
        <>
          <div
            className="modal-backdrop fade show"
            style={{ zIndex: 1050 }}
            onClick={() => !reviewMutation.isPending && setModal(null)}
          />
          <div className="modal fade show d-block" style={{ zIndex: 1055 }} tabIndex="-1">
            <div className="modal-dialog modal-dialog-centered">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title d-flex align-items-center gap-2">
                    {modal.action === 'trial'  && <><i className="bi bi-gift text-info" /> Approve as Free Trial</>}
                    {modal.action === 'active' && <><i className="bi bi-check-circle text-success" /> Approve as Active</>}
                    {modal.action === 'reject' && <><i className="bi bi-x-circle text-danger" /> Reject Request</>}
                  </h5>
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setModal(null)}
                    disabled={reviewMutation.isPending}
                  />
                </div>
                <div className="modal-body">
                  <div className="mb-3 p-3 bg-light rounded-2">
                    <div className="fw-bold">{modal.signup.company_name}</div>
                    <div className="text-muted" style={{ fontSize: '0.875rem' }}>
                      {modal.signup.contact_name} — {modal.signup.email}
                    </div>
                  </div>

                  {modal.action !== 'reject' && (
                    <div className="alert alert-info d-flex gap-2 align-items-start mb-3">
                      <i className="bi bi-info-circle-fill flex-shrink-0" />
                      <small>
                        {modal.action === 'trial'
                          ? 'An approval email will be sent to the applicant. They can log in using the password they set during sign-up.'
                          : 'An approval email will be sent to the applicant. They can log in using the password they set during sign-up.'}
                      </small>
                    </div>
                  )}

                  {modal.action === 'reject' && (
                    <div className="alert alert-warning d-flex gap-2 align-items-start mb-3">
                      <i className="bi bi-exclamation-triangle-fill flex-shrink-0" />
                      <small>
                        A rejection email will be sent to the applicant. Please provide a reason below.
                      </small>
                    </div>
                  )}

                  <div>
                    <label className="form-label fw-semibold">
                      Notes / Reason
                      {modal.action === 'reject' && <span className="text-danger ms-1">*</span>}
                    </label>
                    <textarea
                      className="form-control"
                      value={notes}
                      onChange={(e) => setNotes(e.target.value)}
                      rows={4}
                      placeholder={
                        modal.action === 'reject'
                          ? 'Explain why this request is being rejected…'
                          : 'Optional internal notes…'
                      }
                    />
                  </div>
                </div>
                <div className="modal-footer">
                  <button
                    type="button"
                    className="btn btn-secondary"
                    onClick={() => setModal(null)}
                    disabled={reviewMutation.isPending}
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    className={`btn btn-${
                      modal.action === 'reject' ? 'danger' :
                      modal.action === 'trial'  ? 'info' : 'success'
                    }`}
                    onClick={handleReview}
                    disabled={
                      reviewMutation.isPending ||
                      (modal.action === 'reject' && !notes.trim())
                    }
                  >
                    {reviewMutation.isPending ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" />
                        Processing…
                      </>
                    ) : (
                      <>
                        {modal.action === 'trial'  && <><i className="bi bi-gift me-2" />Approve Trial</>}
                        {modal.action === 'active' && <><i className="bi bi-check-circle me-2" />Approve Active</>}
                        {modal.action === 'reject' && <><i className="bi bi-x-circle me-2" />Reject Request</>}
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
