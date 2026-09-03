import React, { useState, useEffect, useRef } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { shipmentService, userService } from '../../api/client';
import { useAuth } from '../../contexts/AuthContext';
import LoadingSpinner from '../../components/common/LoadingSpinner';

function formatSize(bytes) {
  if (!bytes) return '';
  if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(1)} MB`;
  return `${Math.round(bytes / 1024)} KB`;
}

function toDatetimeLocal(value) {
  if (!value) return '';
  const d = new Date(String(value));
  if (isNaN(d.getTime())) return '';
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function AttachmentIcon({ mimeType }) {
  if (mimeType?.startsWith('image/')) return <i className="bi bi-file-image text-info" />;
  if (mimeType === 'application/pdf')  return <i className="bi bi-file-pdf text-danger" />;
  return <i className="bi bi-file-earmark text-secondary" />;
}

const STATUSES = [
  'Open','Dispatched','Shipper','On Route','Empty',
  'Invoice Sent','Invoice Paid','Invoice Issue','Receiver',
  'Cancel','Delivered','Trailer','TONU','Dispute',
  'Truck Breakdown','BOL Received',
];

const EMPTY_FORM = {
  company_name:      '',
  summary:           '',
  description:       '',
  driver_name:       '',
  broker_name:       '',
  load_no:           '',
  truck_no:          '',
  weight:            '',
  pickup_date:       '',
  delivery_date:     '',
  detention:         '',
  total_pay:         '',
  total_miles:       '',
  trailer_no:        '',
  pickup_location:   '',
  delivery_location: '',
  status:            'Open',
  assigned_users:    [],
};

export default function ShipmentForm() {
  const { id }      = useParams();
  const navigate    = useNavigate();
  const queryClient = useQueryClient();
  const { user }    = useAuth();
  const isEdit      = Boolean(id);

  const [form, setForm]                   = useState(EMPTY_FORM);
  const [pendingFiles, setPendingFiles]   = useState([]);
  const [existingAtts, setExistingAtts]   = useState([]);
  const [uploadingFiles, setUploadingFiles] = useState(false);
  const fileInputRef                      = useRef();

  const { data: shipmentData, isLoading: shipmentLoading } = useQuery({
    queryKey: ['shipment', id],
    queryFn:  () => shipmentService.get(id),
    enabled:  isEdit,
  });

  const { data: usersData } = useQuery({
    queryKey: ['users-list'],
    queryFn:  () => userService.list({ per_page: 100 }),
  });
  const users = usersData?.data || usersData?.users || [];

  const [existingOrderNo, setExistingOrderNo] = useState('');

  useEffect(() => {
    if (shipmentData) {
      const s = shipmentData?.data ?? shipmentData?.shipment ?? shipmentData ?? {};
      setExistingOrderNo(s.order_no || '');
      setExistingAtts(s.attachments || []);
      setForm({
        company_name:      s.company_name      || '',
        summary:           s.summary           || '',
        description:       s.description       || '',
        driver_name:       s.driver_name       || '',
        broker_name:       s.broker_name       || '',
        load_no:           s.load_no           || '',
        truck_no:          s.truck_no          || '',
        weight:            s.weight            ?? '',
        pickup_date:       toDatetimeLocal(s.pickup_date),
        delivery_date:     toDatetimeLocal(s.delivery_date),
        detention:         s.detention         ?? '',
        total_pay:         s.total_pay         ?? '',
        total_miles:       s.total_miles       ?? '',
        trailer_no:        s.trailer_no        || '',
        pickup_location:   s.pickup_location   || '',
        delivery_location: s.delivery_location || '',
        status:            s.status            || 'Open',
        assigned_users: Array.isArray(s.assigned_users)
          ? s.assigned_users.map((u) => (typeof u === 'object' ? u.id : u))
          : (s.assigned_to ? [s.assigned_to] : []),
      });
    }
  }, [shipmentData]);

  const handleChange = (e) => {
    const { name, value } = e.target;
    setForm((prev) => ({ ...prev, [name]: value }));
  };

  const handleUserCheck = (e) => {
    const uid = Number(e.target.value);
    setForm((prev) => ({
      ...prev,
      assigned_users: e.target.checked
        ? [...prev.assigned_users, uid]
        : prev.assigned_users.filter((id) => id !== uid),
    }));
  };

  const mutation = useMutation({
    mutationFn: (data) =>
      isEdit ? shipmentService.update(id, data) : shipmentService.create(data),
    onSuccess: async (res) => {
      const newId = res?.data?.id || res?.shipment?.id || res?.id || id;
      if (pendingFiles.length > 0) {
        setUploadingFiles(true);
        try {
          const fd = new FormData();
          pendingFiles.forEach((f) => fd.append('files[]', f));
          await shipmentService.uploadAttachments(newId, fd);
        } catch {
          toast.error('Ticket saved but some attachments failed to upload');
        } finally {
          setUploadingFiles(false);
        }
      }
      toast.success(isEdit ? 'Ticket updated successfully' : 'Ticket created successfully');
      queryClient.invalidateQueries({ queryKey: ['shipments'] });
      if (isEdit) queryClient.invalidateQueries({ queryKey: ['shipment', id] });
      navigate(`/shipments/${newId}`);
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to save issue'),
  });

  const deleteAttMutation = useMutation({
    mutationFn: (attId) => shipmentService.deleteAttachment(id, attId),
    onSuccess: (_, attId) => setExistingAtts((prev) => prev.filter((a) => a.id !== attId)),
    onError: () => toast.error('Failed to delete attachment'),
  });

  const handleSubmit = (e) => {
    e.preventDefault();
    const required = [
      ['summary',     'Summary'],
      ['description', 'Description'],
      ['driver_name', 'Driver Name'],
      ['broker_name', 'Broker Name'],
      ['load_no',     'Load Number'],
      ['truck_no',    'Truck Number'],
      ['weight',      'Weight'],
      ['total_pay',   'Total Pay'],
      ['total_miles', 'Total Miles'],
    ];
    for (const [field, label] of required) {
      if (!String(form[field]).trim()) {
        toast.error(`${label} is required`);
        return;
      }
    }
    if (form.pickup_date && form.delivery_date && form.delivery_date < form.pickup_date) {
      toast.error('Delivery Date cannot be before Pickup Date');
      return;
    }
    mutation.mutate(form);
  };

  if (isEdit && shipmentLoading) return <LoadingSpinner fullPage />;

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className={`bi ${isEdit ? 'bi-pencil-square' : 'bi-plus-circle'} me-2 text-primary`} />
          {isEdit ? 'Edit Ticket' : 'New Ticket'}
        </h1>
        <button
          className="btn btn-outline-secondary"
          onClick={() => navigate(isEdit ? `/shipments/${id}` : '/shipments')}
        >
          <i className="bi bi-arrow-left me-2" />
          Cancel
        </button>
      </div>

      <form onSubmit={handleSubmit} noValidate>
        <div className="row g-4">
          {/* ── Left column: main fields ── */}
          <div className="col-lg-8">

            {/* Core issue details in Eventum order */}
            <div className="content-card mb-4">
              <div className="card-header-custom">
                <i className="bi bi-truck" />
                Ticket Details
              </div>
              <div className="p-4">
                <div className="row g-3">

                  {/* Summary */}
                  <div className="col-12">
                    <label className="form-label fw-semibold">Summary <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control"
                      name="summary"
                      value={form.summary}
                      onChange={handleChange}
                      placeholder="Brief summary of the ticket"
                    />
                  </div>

                  {/* Description */}
                  <div className="col-12">
                    <label className="form-label fw-semibold">Description <span className="text-danger">*</span></label>
                    <textarea
                      className="form-control"
                      name="description"
                      value={form.description}
                      onChange={handleChange}
                      rows={4}
                      placeholder="Additional notes, instructions, commodity details…"
                    />
                  </div>

                  {/* Order No + Company */}
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Order Number <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control bg-light"
                      value={isEdit ? existingOrderNo : 'Auto-generated on save'}
                      readOnly
                      style={{ cursor: 'default', color: isEdit ? '#212529' : '#6c757d' }}
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Company</label>
                    <input
                      type="text"
                      className="form-control"
                      name="company_name"
                      value={form.company_name}
                      onChange={handleChange}
                      placeholder="Enter company name"
                    />
                  </div>

                  {/* Driver Name + Broker Name */}
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Driver Name <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control"
                      name="driver_name"
                      value={form.driver_name}
                      onChange={handleChange}
                      placeholder="John Doe"
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Broker Name <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control"
                      name="broker_name"
                      value={form.broker_name}
                      onChange={handleChange}
                      placeholder="Echo Freight"
                    />
                  </div>

                  {/* Load No + Truck No */}
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Load Number <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control"
                      name="load_no"
                      value={form.load_no}
                      onChange={handleChange}
                      placeholder="LOAD-001"
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Truck Number <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control"
                      name="truck_no"
                      value={form.truck_no}
                      onChange={handleChange}
                      placeholder="e.g. TRK42"
                    />
                  </div>

                  {/* Weight + Pickup Date + Delivery Date */}
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Weight (lbs) <span className="text-danger">*</span></label>
                    <input
                      type="number"
                      className="form-control"
                      name="weight"
                      value={form.weight}
                      onChange={handleChange}
                      placeholder="42000"
                      min="0"
                    />
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Pickup Date &amp; Time</label>
                    <input
                      type="datetime-local"
                      className="form-control"
                      name="pickup_date"
                      value={form.pickup_date}
                      onChange={handleChange}
                    />
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Delivery Date &amp; Time</label>
                    <input
                      type="datetime-local"
                      className="form-control"
                      name="delivery_date"
                      value={form.delivery_date}
                      onChange={handleChange}
                      min={form.pickup_date || undefined}
                    />
                  </div>

                  {/* Detention + Total Pay + Total Miles */}
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Accessorial ($)</label>
                    <div className="input-group">
                      <span className="input-group-text">$</span>
                      <input
                        type="number"
                        className="form-control"
                        name="detention"
                        value={form.detention}
                        onChange={handleChange}
                        placeholder="0.00"
                        step="0.01"
                        min="0"
                      />
                    </div>
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Total Pay ($) <span className="text-danger">*</span></label>
                    <div className="input-group">
                      <span className="input-group-text">$</span>
                      <input
                        type="number"
                        className="form-control"
                        name="total_pay"
                        value={form.total_pay}
                        onChange={handleChange}
                        placeholder="0.00"
                        step="0.01"
                        min="0"
                      />
                    </div>
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Total Miles <span className="text-danger">*</span></label>
                    <div className="input-group">
                      <input
                        type="number"
                        className="form-control"
                        name="total_miles"
                        value={form.total_miles}
                        onChange={handleChange}
                        placeholder="0"
                        min="0"
                      />
                      <span className="input-group-text">mi</span>
                    </div>
                  </div>

                  {/* Revenue per mile */}
                  {form.total_pay && form.total_miles && Number(form.total_miles) > 0 && (
                    <div className="col-12">
                      <div className="alert alert-info py-2 mb-0">
                        <small>
                          <strong>Revenue/Mile:</strong>{' '}
                          ${(Number(form.total_pay) / Number(form.total_miles)).toFixed(3)}
                        </small>
                      </div>
                    </div>
                  )}
                </div>
              </div>
            </div>

            {/* Additional fields (not in Eventum sequence) */}
            <div className="content-card">
              <div className="card-header-custom">
                <i className="bi bi-three-dots" />
                Additional Details
              </div>
              <div className="p-4">
                <div className="row g-3">
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Trailer Number</label>
                    <input
                      type="text"
                      className="form-control"
                      name="trailer_no"
                      value={form.trailer_no}
                      onChange={handleChange}
                      placeholder="e.g. TRL101"
                    />
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Pickup Location</label>
                    <input
                      type="text"
                      className="form-control"
                      name="pickup_location"
                      value={form.pickup_location}
                      onChange={handleChange}
                      placeholder="Chicago, IL"
                    />
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Delivery Location</label>
                    <input
                      type="text"
                      className="form-control"
                      name="delivery_location"
                      value={form.delivery_location}
                      onChange={handleChange}
                      placeholder="Dallas, TX"
                    />
                  </div>
                </div>
              </div>
            </div>
          </div>

          {/* ── Right column: Status & Assignment + Attachments ── */}
          <div className="col-lg-4">
            <div className="content-card">
              <div className="card-header-custom">
                <i className="bi bi-gear" />
                Status &amp; Assignment
              </div>
              <div className="p-4">
                <div className="mb-3">
                  <label className="form-label fw-semibold">Status</label>
                  <select
                    className="form-select"
                    name="status"
                    value={form.status}
                    onChange={handleChange}
                  >
                    {STATUSES.map((s) => (
                      <option key={s} value={s}>{s}</option>
                    ))}
                  </select>
                </div>

                {users.length > 0 && (
                  <div className="mb-3">
                    <label className="form-label fw-semibold">Add User</label>
                    <div
                      className="border rounded p-2"
                      style={{ maxHeight: 220, overflowY: 'auto', background: '#fff' }}
                    >
                      {users.map((u) => (
                        <div key={u.id} className="form-check">
                          <input
                            className="form-check-input"
                            type="checkbox"
                            id={`user-${u.id}`}
                            value={u.id}
                            checked={form.assigned_users.includes(u.id)}
                            onChange={handleUserCheck}
                          />
                          <label className="form-check-label" htmlFor={`user-${u.id}`}>
                            {u.full_name || `${u.first_name} ${u.last_name}`}
                          </label>
                        </div>
                      ))}
                    </div>
                  </div>
                )}

                <div className="d-grid gap-2 mt-4">
                  <button
                    type="submit"
                    className="btn btn-primary py-2 fw-semibold"
                    disabled={mutation.isPending || uploadingFiles}
                  >
                    {uploadingFiles ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" />
                        Uploading files…
                      </>
                    ) : mutation.isPending ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" />
                        Saving…
                      </>
                    ) : (
                      <>
                        <i className={`bi ${isEdit ? 'bi-check-circle' : 'bi-plus-circle'} me-2`} />
                        {isEdit ? 'Update Ticket' : 'Create Ticket'}
                      </>
                    )}
                  </button>
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    onClick={() => navigate(isEdit ? `/shipments/${id}` : '/shipments')}
                    disabled={mutation.isPending || uploadingFiles}
                  >
                    Cancel
                  </button>
                </div>
              </div>
            </div>

            {/* Attachments card */}
            <div className="content-card mt-4">
              <div className="card-header-custom">
                <i className="bi bi-paperclip" />
                Attachments
              </div>
              <div className="p-3">
                {/* Existing attachments (edit mode) */}
                {existingAtts.length > 0 && (
                  <div className="mb-3">
                    {existingAtts.map((att) => (
                      <div
                        key={att.id}
                        className="d-flex align-items-center gap-2 p-2 rounded border mb-1"
                        style={{ fontSize: '0.82rem' }}
                      >
                        <AttachmentIcon mimeType={att.mime_type} />
                        <a
                          href={`/uploads/shipments/${att.stored_path}`}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="text-truncate flex-grow-1 text-decoration-none"
                          title={att.original_name}
                        >
                          {att.original_name}
                        </a>
                        <span className="text-muted flex-shrink-0">{formatSize(att.file_size)}</span>
                        <button
                          type="button"
                          className="btn btn-link p-0 text-danger flex-shrink-0"
                          style={{ fontSize: '0.8rem' }}
                          title="Remove"
                          onClick={() => deleteAttMutation.mutate(att.id)}
                          disabled={deleteAttMutation.isPending}
                        >
                          <i className="bi bi-trash3" />
                        </button>
                      </div>
                    ))}
                  </div>
                )}

                {/* Pending new files */}
                {pendingFiles.length > 0 && (
                  <div className="mb-2">
                    {pendingFiles.map((f, i) => (
                      <div
                        key={i}
                        className="d-flex align-items-center gap-2 p-2 rounded border border-primary mb-1"
                        style={{ fontSize: '0.82rem', background: '#f0f4ff' }}
                      >
                        <AttachmentIcon mimeType={f.type} />
                        <span className="text-truncate flex-grow-1">{f.name}</span>
                        <span className="text-muted flex-shrink-0">{formatSize(f.size)}</span>
                        <button
                          type="button"
                          className="btn btn-link p-0 text-danger flex-shrink-0"
                          style={{ fontSize: '0.8rem' }}
                          onClick={() => setPendingFiles((prev) => prev.filter((_, j) => j !== i))}
                        >
                          <i className="bi bi-x-lg" />
                        </button>
                      </div>
                    ))}
                  </div>
                )}

                <button
                  type="button"
                  className="btn btn-outline-secondary btn-sm w-100"
                  onClick={() => fileInputRef.current?.click()}
                >
                  <i className="bi bi-paperclip me-2" />
                  Add Files (Images / PDF)
                </button>
                <input
                  ref={fileInputRef}
                  type="file"
                  multiple
                  className="d-none"
                  accept=".jpg,.jpeg,.png,.gif,.pdf"
                  onChange={(e) => {
                    const files = Array.from(e.target.files);
                    e.target.value = '';
                    setPendingFiles((prev) => [...prev, ...files]);
                  }}
                />
                <p className="text-muted mt-2 mb-0" style={{ fontSize: '0.75rem' }}>
                  Accepted: JPG, PNG, GIF, PDF · Max 20 MB each
                </p>
              </div>
            </div>
          </div>
        </div>
      </form>
    </div>
  );
}
