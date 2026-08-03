import React, { useState } from 'react';
import { Link, useParams, useNavigate } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { shipmentService } from '../../api/client';
import StatusBadge from '../../components/common/StatusBadge';
import LoadingSpinner from '../../components/common/LoadingSpinner';
import ConfirmModal from '../../components/common/ConfirmModal';
import { formatDate, formatDateTime } from '../../utils/format';

const STATUSES = [
  'Open','Dispatched','Shipper','On Route','Empty',
  'Invoice Sent','Invoice Paid','Invoice Issue','Receiver',
  'Cancel','Delivered','Trailer','TONU','Dispute',
  'Truck Breakdown','BOL Received',
];

function DetailRow({ label, value }) {
  return (
    <div className="row mb-2">
      <div className="col-5 col-sm-4 text-muted" style={{ fontSize: '0.85rem' }}>{label}</div>
      <div className="col-7 col-sm-8 fw-semibold" style={{ fontSize: '0.9rem' }}>{value ?? '—'}</div>
    </div>
  );
}

function userName(user) {
  if (!user) return null;
  if (typeof user === 'object') return user.full_name || `${user.first_name ?? ''} ${user.last_name ?? ''}`.trim() || null;
  return null;
}

export default function ShipmentView() {
  const { id }      = useParams();
  const navigate    = useNavigate();
  const queryClient = useQueryClient();

  const [newStatus,  setNewStatus]  = useState('');
  const [statusNote, setStatusNote] = useState('');
  const [showDelete, setShowDelete] = useState(false);

  const { data, isPending, isError } = useQuery({
    queryKey: ['shipment', id],
    queryFn:  () => shipmentService.get(id),
  });

  const statusMutation = useMutation({
    mutationFn: (payload) => shipmentService.updateStatus(id, payload),
    onSuccess: () => {
      toast.success('Status updated successfully');
      setNewStatus('');
      setStatusNote('');
      queryClient.invalidateQueries({ queryKey: ['shipment', id] });
      queryClient.invalidateQueries({ queryKey: ['shipments'] });
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to update status'),
  });

  const deleteMutation = useMutation({
    mutationFn: () => shipmentService.delete(id),
    onSuccess: () => {
      toast.success('Issue deleted');
      queryClient.invalidateQueries({ queryKey: ['shipments'] });
      navigate('/shipments');
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to delete'),
  });

  const handleStatusUpdate = (e) => {
    e.preventDefault();
    if (!newStatus) { toast.error('Please select a status'); return; }
    statusMutation.mutate({ status: newStatus, notes: statusNote });
  };

  if (isPending) return <LoadingSpinner fullPage />;

  if (isError) {
    return (
      <div className="alert alert-danger m-4">
        Failed to load issue.{' '}
        <Link to="/shipments">Back to list</Link>
      </div>
    );
  }

  // Unwrap { data: shipment } envelope
  const s       = data?.data ?? data?.shipment ?? data ?? {};
  const history = s.status_history ?? [];

  const revenuePerMile =
    s.total_pay && s.total_miles && Number(s.total_miles) > 0
      ? (Number(s.total_pay) / Number(s.total_miles)).toFixed(3)
      : null;

  return (
    <div>
      <div className="page-header">
        <div>
          <h1 className="page-title">
            <i className="bi bi-truck me-2 text-primary" />
            Issue #{s.order_no || s.id}
          </h1>
          <div className="d-flex align-items-center gap-2 mt-1">
            <StatusBadge status={s.status} />
            <small className="text-muted">ID: {s.id}</small>
          </div>
        </div>
        <div className="d-flex gap-2">
          <Link to={`/shipments/${id}/edit`} className="btn btn-outline-primary">
            <i className="bi bi-pencil me-2" />Edit
          </Link>
          <button className="btn btn-outline-danger" onClick={() => setShowDelete(true)}>
            <i className="bi bi-trash me-2" />Delete
          </button>
          <Link to="/shipments" className="btn btn-outline-secondary">
            <i className="bi bi-arrow-left me-2" />Back
          </Link>
        </div>
      </div>

      <div className="row g-4">
        {/* Details */}
        <div className="col-lg-8">
          <div className="content-card mb-4">
            <div className="card-header-custom">
              <i className="bi bi-info-circle" />
              Issue Details
            </div>
            <div className="p-4">
              <div className="row">
                <div className="col-12 mb-3">
                  <DetailRow label="Company Name" value={s.company?.name} />
                </div>
                <div className="col-md-6">
                  <DetailRow label="Order Number"      value={s.order_no} />
                  <DetailRow label="Load Number"       value={s.load_no} />
                  <DetailRow label="Driver"            value={s.driver_name} />
                  <DetailRow label="Broker"            value={s.broker_name} />
                  <DetailRow label="Truck #"           value={s.truck_no} />
                  <DetailRow label="Trailer #"         value={s.trailer_no} />
                  <DetailRow label="Weight"            value={s.weight ? `${s.weight} lbs` : null} />
                </div>
                <div className="col-md-6">
                  <DetailRow label="Pickup Date"       value={formatDate(s.pickup_date)} />
                  <DetailRow label="Delivery Date"     value={formatDate(s.delivery_date)} />
                  <DetailRow label="Pickup Location"   value={s.pickup_location} />
                  <DetailRow label="Delivery Location" value={s.delivery_location} />
                  <DetailRow
                    label="Assigned To"
                    value={
                      s.assigned_users?.length > 0
                        ? s.assigned_users.map((u) => userName(u)).filter(Boolean).join(', ')
                        : userName(s.assigned_to) || null
                    }
                  />
                  <DetailRow label="Created By"        value={userName(s.created_by)} />
                  <DetailRow label="Created At"        value={formatDateTime(s.created_at)} />
                </div>
              </div>
              {s.summary && (
                <div className="mt-3">
                  <div className="text-muted mb-1" style={{ fontSize: '0.85rem' }}>Summary</div>
                  <p className="mb-0">{s.summary}</p>
                </div>
              )}
              {s.description && (
                <div className="mt-3">
                  <div className="text-muted mb-1" style={{ fontSize: '0.85rem' }}>Description / Notes</div>
                  <p className="mb-0" style={{ whiteSpace: 'pre-wrap' }}>{s.description}</p>
                </div>
              )}
            </div>
          </div>

          {/* Status history */}
          <div className="content-card">
            <div className="card-header-custom">
              <i className="bi bi-clock-history" />
              Status History
            </div>
            <div className="p-4">
              {history.length === 0 ? (
                <p className="text-muted">No status history available.</p>
              ) : (
                <div className="timeline">
                  {history.map((h, i) => (
                    <div key={i} className="timeline-item">
                      <div className="timeline-dot" />
                      <div className="d-flex align-items-start gap-3">
                        <div className="flex-grow-1">
                          <div className="d-flex align-items-center gap-2 mb-1">
                            <StatusBadge status={h.new_status} />
                            {h.changed_by && (
                              <small className="text-muted">by {userName(h.changed_by)}</small>
                            )}
                          </div>
                          {h.notes && (
                            <p className="timeline-text mb-1">{h.notes}</p>
                          )}
                          <span className="timeline-time">
                            {formatDateTime(h.changed_at)}
                          </span>
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        </div>

        {/* Right column */}
        <div className="col-lg-4">
          <div className="content-card mb-4">
            <div className="card-header-custom">
              <i className="bi bi-currency-dollar" />
              Financial Summary
            </div>
            <div className="p-4">
              <div className="d-flex justify-content-between align-items-center mb-3">
                <span className="text-muted">Total Pay</span>
                <span className="fw-bold fs-5 text-success">
                  {s.total_pay != null ? `$${Number(s.total_pay).toFixed(2)}` : '—'}
                </span>
              </div>
              <div className="d-flex justify-content-between align-items-center mb-3">
                <span className="text-muted">Detention</span>
                <span className="fw-semibold">
                  {s.detention != null ? `$${Number(s.detention).toFixed(2)}` : '—'}
                </span>
              </div>
              <div className="d-flex justify-content-between align-items-center mb-3">
                <span className="text-muted">Total Miles</span>
                <span className="fw-semibold">
                  {s.total_miles != null ? `${s.total_miles} mi` : '—'}
                </span>
              </div>
              {revenuePerMile && (
                <>
                  <hr />
                  <div className="d-flex justify-content-between align-items-center">
                    <span className="text-muted">Revenue / Mile</span>
                    <span className="fw-bold text-primary">${revenuePerMile}</span>
                  </div>
                </>
              )}
            </div>
          </div>

          <div className="content-card">
            <div className="card-header-custom">
              <i className="bi bi-arrow-clockwise" />
              Update Status
            </div>
            <div className="p-4">
              <form onSubmit={handleStatusUpdate}>
                <div className="mb-3">
                  <label className="form-label fw-semibold">New Status</label>
                  <select
                    className="form-select"
                    value={newStatus}
                    onChange={(e) => setNewStatus(e.target.value)}
                  >
                    <option value="">— Select status —</option>
                    {STATUSES.filter((st) => st !== s.status).map((st) => (
                      <option key={st} value={st}>{st}</option>
                    ))}
                  </select>
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Note (optional)</label>
                  <textarea
                    className="form-control"
                    value={statusNote}
                    onChange={(e) => setStatusNote(e.target.value)}
                    rows={3}
                    placeholder="Add a note about this status change…"
                  />
                </div>
                <button
                  type="submit"
                  className="btn btn-primary w-100"
                  disabled={statusMutation.isPending || !newStatus}
                >
                  {statusMutation.isPending ? (
                    <><span className="spinner-border spinner-border-sm me-2" />Updating…</>
                  ) : (
                    <><i className="bi bi-check-circle me-2" />Update Status</>
                  )}
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>

      <ConfirmModal
        show={showDelete}
        title="Delete Issue"
        message={`Are you sure you want to delete issue #${s.order_no || s.id}? This cannot be undone.`}
        onConfirm={() => deleteMutation.mutate()}
        onCancel={() => setShowDelete(false)}
        loading={deleteMutation.isPending}
        variant="danger"
        confirmLabel="Delete"
      />
    </div>
  );
}
