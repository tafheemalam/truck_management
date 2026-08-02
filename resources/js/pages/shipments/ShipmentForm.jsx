import React, { useState, useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { shipmentService, userService } from '../../api/client';
import { useAuth } from '../../contexts/AuthContext';
import LoadingSpinner from '../../components/common/LoadingSpinner';

const STATUSES = [
  'Open','Dispatched','Shipper','On Route','Empty',
  'Invoice Sent','Invoice Paid','Invoice Issue','Receiver',
  'Cancel','Delivered','Trailer','TONU','Dispute',
  'Truck Breakdown','BOL Received',
];

const EMPTY_FORM = {
  driver_name:       '',
  broker_name:       '',
  load_no:           '',
  truck_no:          '',
  trailer_no:        '',
  weight:            '',
  pickup_date:       '',
  delivery_date:     '',
  pickup_location:   '',
  delivery_location: '',
  summary:           '',
  description:       '',
  detention:         '',
  total_pay:         '',
  total_miles:       '',
  status:            'Open',
  assigned_to:       '',
};

export default function ShipmentForm() {
  const { id }      = useParams();
  const navigate    = useNavigate();
  const queryClient = useQueryClient();
  const { user }    = useAuth();
  const isEdit      = Boolean(id);

  const [form, setForm] = useState(EMPTY_FORM);

  // Fetch existing shipment on edit
  const { data: shipmentData, isLoading: shipmentLoading } = useQuery({
    queryKey: ['shipment', id],
    queryFn:  () => shipmentService.get(id),
    enabled:  isEdit,
  });

  // Fetch users for "assigned to" dropdown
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
      setForm({
        driver_name:       s.driver_name       || '',
        broker_name:       s.broker_name       || '',
        load_no:           s.load_no           || '',
        truck_no:          s.truck_no          || '',
        trailer_no:        s.trailer_no        || '',
        weight:            s.weight            ?? '',
        // Slice to YYYY-MM-DD — API may return full ISO datetime string
        pickup_date:       s.pickup_date   ? String(s.pickup_date).substring(0, 10)   : '',
        delivery_date:     s.delivery_date ? String(s.delivery_date).substring(0, 10) : '',
        pickup_location:   s.pickup_location   || '',
        delivery_location: s.delivery_location || '',
        summary:           s.summary           || '',
        description:       s.description       || '',
        detention:         s.detention         ?? '',
        total_pay:         s.total_pay         ?? '',
        total_miles:       s.total_miles       ?? '',
        status:            s.status            || 'Open',
        // assigned_to is eager-loaded as an object; extract the id for the form
        assigned_to: (typeof s.assigned_to === 'object' ? s.assigned_to?.id : s.assigned_to) ?? '',
      });
    }
  }, [shipmentData]);

  const handleChange = (e) => {
    const { name, value } = e.target;
    setForm((prev) => ({ ...prev, [name]: value }));
  };

  const mutation = useMutation({
    mutationFn: (data) =>
      isEdit ? shipmentService.update(id, data) : shipmentService.create(data),
    onSuccess: (res) => {
      toast.success(isEdit ? 'Issue updated successfully' : 'Issue created successfully');
      queryClient.invalidateQueries({ queryKey: ['shipments'] });
      if (isEdit) {
        queryClient.invalidateQueries({ queryKey: ['shipment', id] });
      }
      const newId = res?.data?.id || res?.shipment?.id || res?.id || id;
      navigate(`/shipments/${newId}`);
    },
    onError: (err) => {
      toast.error(err.userMessage || 'Failed to save issue');
    },
  });

  const handleSubmit = (e) => {
    e.preventDefault();
    const required = [
      ['driver_name', 'Driver Name'],
      ['broker_name', 'Broker Name'],
      ['load_no',     'Load Number'],
      ['truck_no',    'Truck Number'],
      ['weight',      'Weight'],
      ['total_pay',   'Total Pay'],
      ['total_miles', 'Total Miles'],
      ['summary',     'Summary'],
      ['description', 'Description'],
    ];
    for (const [field, label] of required) {
      if (!String(form[field]).trim()) {
        toast.error(`${label} is required`);
        return;
      }
    }
    mutation.mutate(form);
  };

  if (isEdit && shipmentLoading) return <LoadingSpinner fullPage />;

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className={`bi ${isEdit ? 'bi-pencil-square' : 'bi-plus-circle'} me-2 text-primary`} />
          {isEdit ? 'Edit Issue' : 'New Issue'}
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
          {/* Left column: Issue details */}
          <div className="col-lg-7">
            <div className="content-card">
              <div className="card-header-custom">
                <i className="bi bi-truck" />
                Issue Details
              </div>
              <div className="p-4">
                <div className="row g-3">
                  <div className="col-12">
                    <label className="form-label fw-semibold">Company Name <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control bg-light"
                      value={user?.company_name || '—'}
                      readOnly
                      style={{ cursor: 'default' }}
                    />
                  </div>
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
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Truck Number <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control"
                      name="truck_no"
                      value={form.truck_no}
                      onChange={handleChange}
                      placeholder="TRK-42"
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Trailer Number</label>
                    <input
                      type="text"
                      className="form-control"
                      name="trailer_no"
                      value={form.trailer_no}
                      onChange={handleChange}
                      placeholder="TRL-101"
                    />
                  </div>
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
                    <label className="form-label fw-semibold">Pickup Date</label>
                    <input
                      type="date"
                      className="form-control"
                      name="pickup_date"
                      value={form.pickup_date}
                      onChange={handleChange}
                    />
                  </div>
                  <div className="col-md-4">
                    <label className="form-label fw-semibold">Delivery Date</label>
                    <input
                      type="date"
                      className="form-control"
                      name="delivery_date"
                      value={form.delivery_date}
                      onChange={handleChange}
                    />
                  </div>
                  <div className="col-md-6">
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
                  <div className="col-md-6">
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
                  <div className="col-12">
                    <label className="form-label fw-semibold">Summary <span className="text-danger">*</span></label>
                    <input
                      type="text"
                      className="form-control"
                      name="summary"
                      value={form.summary}
                      onChange={handleChange}
                      placeholder="Brief summary of the issue"
                    />
                  </div>
                  <div className="col-12">
                    <label className="form-label fw-semibold">Description / Notes <span className="text-danger">*</span></label>
                    <textarea
                      className="form-control"
                      name="description"
                      value={form.description}
                      onChange={handleChange}
                      rows={4}
                      placeholder="Additional notes, instructions, commodity details…"
                    />
                  </div>
                </div>
              </div>
            </div>
          </div>

          {/* Right column: Financial + status */}
          <div className="col-lg-5">
            <div className="content-card mb-4">
              <div className="card-header-custom">
                <i className="bi bi-currency-dollar" />
                Financial Details
              </div>
              <div className="p-4">
                <div className="row g-3">
                  <div className="col-12">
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
                  <div className="col-12">
                    <label className="form-label fw-semibold">Detention ($)</label>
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
                  <div className="col-12">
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
                  {/* Revenue per mile calculation */}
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

            <div className="content-card">
              <div className="card-header-custom">
                <i className="bi bi-gear" />
                Status & Assignment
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
                <div className="mb-3">
                  <label className="form-label fw-semibold">Assigned To</label>
                  <select
                    className="form-select"
                    name="assigned_to"
                    value={form.assigned_to}
                    onChange={handleChange}
                  >
                    <option value="">Unassigned</option>
                    {users.map((u) => (
                      <option key={u.id} value={u.id}>
                        {u.full_name || `${u.first_name} ${u.last_name}`}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="d-grid gap-2 mt-4">
                  <button
                    type="submit"
                    className="btn btn-primary py-2 fw-semibold"
                    disabled={mutation.isPending}
                  >
                    {mutation.isPending ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" />
                        Saving…
                      </>
                    ) : (
                      <>
                        <i className={`bi ${isEdit ? 'bi-check-circle' : 'bi-plus-circle'} me-2`} />
                        {isEdit ? 'Update Issue' : 'Create Issue'}
                      </>
                    )}
                  </button>
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    onClick={() => navigate(isEdit ? `/shipments/${id}` : '/shipments')}
                    disabled={mutation.isPending}
                  >
                    Cancel
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </form>
    </div>
  );
}
