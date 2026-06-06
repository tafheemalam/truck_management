import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { saService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';
import ConfirmModal from '../../components/common/ConfirmModal';

const EMPTY_TIER = {
  name:          '',
  description:   '',
  price_monthly: '',
  price_yearly:  '',
  max_users:     '',
  max_shipments: '',
  features:      '',
  status:        'active',
};

export default function PricingTiers() {
  const queryClient = useQueryClient();

  const [modal,     setModal]     = useState(null); // null | 'add' | tier object
  const [form,      setForm]      = useState(EMPTY_TIER);
  const [deleteId,  setDeleteId]  = useState(null);
  const [deleteName, setDeleteName] = useState('');

  const { data, isLoading, isError } = useQuery({
    queryKey: ['sa-pricing-tiers'],
    queryFn:  saService.getPricingTiers,
  });

  const saveMutation = useMutation({
    mutationFn: (data) => {
      const isEdit = modal && modal !== 'add';
      const payload = {
        ...data,
        features: typeof data.features === 'string'
          ? data.features.split(',').map((f) => f.trim()).filter(Boolean)
          : data.features,
      };
      return saService.savePricingTier(isEdit ? modal.id : null, payload);
    },
    onSuccess: () => {
      toast.success(modal === 'add' ? 'Tier created' : 'Tier updated');
      queryClient.invalidateQueries({ queryKey: ['sa-pricing-tiers'] });
      setModal(null);
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to save'),
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => saService.deletePricingTier(id),
    onSuccess: () => {
      toast.success('Tier deleted');
      queryClient.invalidateQueries({ queryKey: ['sa-pricing-tiers'] });
      setDeleteId(null);
    },
    onError: (err) => {
      toast.error(err.userMessage || 'Failed to delete');
      setDeleteId(null);
    },
  });

  const toggleMutation = useMutation({
    mutationFn: ({ id, status }) => saService.savePricingTier(id, { status: status === 'active' ? 'inactive' : 'active' }),
    onSuccess: (_, vars) => {
      toast.success(vars.status === 'active' ? 'Tier deactivated' : 'Tier activated');
      queryClient.invalidateQueries({ queryKey: ['sa-pricing-tiers'] });
    },
    onError: (err) => toast.error(err.userMessage || 'Toggle failed'),
  });

  const openAdd = () => {
    setForm(EMPTY_TIER);
    setModal('add');
  };

  const openEdit = (tier) => {
    setForm({
      name:          tier.name          || '',
      description:   tier.description   || '',
      price_monthly: tier.price_monthly ?? '',
      price_yearly:  tier.price_yearly  ?? '',
      max_users:     tier.max_users     ?? '',
      max_shipments: tier.max_shipments ?? '',
      features:      Array.isArray(tier.features) ? tier.features.join(', ') : (tier.features || ''),
      status:        tier.status || 'active',
    });
    setModal(tier);
  };

  const handleChange = (e) => {
    const { name, value, type, checked } = e.target;
    setForm((prev) => ({ ...prev, [name]: type === 'checkbox' ? checked : value }));
  };

  const tiers = data?.data || data?.tiers || data || [];

  if (isLoading) return <LoadingSpinner fullPage />;

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-box-seam me-2 text-primary" />
          Pricing Packages
        </h1>
        <button className="btn btn-primary" onClick={openAdd}>
          <i className="bi bi-plus-lg me-2" />
          Add Tier
        </button>
      </div>

      {isError && (
        <div className="alert alert-danger">Failed to load pricing tiers.</div>
      )}

      {/* 3-column card grid */}
      <div className="row g-4">
        {tiers.length === 0 && !isLoading && (
          <div className="col-12 text-center text-muted py-5">
            <i className="bi bi-box-seam fs-3 d-block mb-2" />
            No pricing tiers configured yet.
          </div>
        )}
        {tiers.map((tier) => (
          <div key={tier.id} className="col-md-4">
            <div className={`content-card h-100 ${tier.status !== 'active' ? 'opacity-60' : ''}`}>
              <div className="p-4">
                <div className="d-flex align-items-start justify-content-between mb-2">
                  <h5 className="fw-bold mb-0">{tier.name}</h5>
                  <div className="d-flex gap-1 align-items-center">
                    {tier.status === 'active' ? (
                      <span className="badge text-bg-success">Active</span>
                    ) : (
                      <span className="badge text-bg-secondary">Inactive</span>
                    )}
                  </div>
                </div>
                <p className="text-muted" style={{ fontSize: '0.875rem' }}>
                  {tier.description}
                </p>

                <div className="plan-price mb-1">
                  <sup>$</sup>{tier.price_monthly}<sub>/mo</sub>
                </div>
                {tier.price_yearly && (
                  <p className="text-muted mb-3" style={{ fontSize: '0.8rem' }}>
                    ${tier.price_yearly}/year
                  </p>
                )}

                <div className="mb-3">
                  <div className="d-flex gap-2 mb-1" style={{ fontSize: '0.8rem' }}>
                    <i className="bi bi-people text-primary" />
                    <span>
                      {tier.max_users === -1 ? 'Unlimited users' : `Up to ${tier.max_users} users`}
                    </span>
                  </div>
                  <div className="d-flex gap-2 mb-2" style={{ fontSize: '0.8rem' }}>
                    <i className="bi bi-truck text-primary" />
                    <span>
                      {tier.max_shipments === -1
                        ? 'Unlimited shipments'
                        : `${tier.max_shipments} shipments/mo`}
                    </span>
                  </div>
                  {(tier.features || []).map((f, i) => (
                    <div key={i} className="plan-feature">
                      <i className="bi bi-check-circle-fill" />
                      <span style={{ fontSize: '0.8rem' }}>{f}</span>
                    </div>
                  ))}
                </div>

                <div className="d-flex gap-2 mt-auto">
                  <button
                    className="btn btn-sm btn-outline-primary flex-grow-1"
                    onClick={() => openEdit(tier)}
                  >
                    <i className="bi bi-pencil me-1" />Edit
                  </button>
                  <button
                    className={`btn btn-sm ${tier.status === 'active' ? 'btn-outline-warning' : 'btn-outline-success'}`}
                    onClick={() => toggleMutation.mutate({ id: tier.id, status: tier.status })}
                    disabled={toggleMutation.isPending}
                    title={tier.status === 'active' ? 'Deactivate' : 'Activate'}
                  >
                    <i className={`bi ${tier.status === 'active' ? 'bi-toggle-on' : 'bi-toggle-off'}`} />
                  </button>
                  <button
                    className="btn btn-sm btn-outline-danger"
                    onClick={() => { setDeleteId(tier.id); setDeleteName(tier.name); }}
                    title="Delete"
                  >
                    <i className="bi bi-trash" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        ))}
      </div>

      {/* Add/Edit Modal */}
      {modal !== null && (
        <>
          <div className="modal-backdrop fade show" style={{ zIndex: 1050 }} onClick={() => !saveMutation.isPending && setModal(null)} />
          <div className="modal fade show d-block" style={{ zIndex: 1055 }} tabIndex="-1">
            <div className="modal-dialog modal-dialog-centered modal-lg">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title">
                    {modal === 'add' ? 'Add Pricing Tier' : `Edit — ${modal.name}`}
                  </h5>
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setModal(null)}
                    disabled={saveMutation.isPending}
                  />
                </div>
                <div className="modal-body">
                  <div className="row g-3">
                    <div className="col-md-6">
                      <label className="form-label fw-semibold">Name <span className="text-danger">*</span></label>
                      <input type="text" className="form-control" name="name" value={form.name} onChange={handleChange} placeholder="e.g. Starter, Pro, Enterprise" />
                    </div>
                    <div className="col-md-6">
                      <label className="form-label fw-semibold">Description</label>
                      <input type="text" className="form-control" name="description" value={form.description} onChange={handleChange} placeholder="Brief description" />
                    </div>
                    <div className="col-md-4">
                      <label className="form-label fw-semibold">Monthly Price ($) <span className="text-danger">*</span></label>
                      <div className="input-group">
                        <span className="input-group-text">$</span>
                        <input type="number" className="form-control" name="price_monthly" value={form.price_monthly} onChange={handleChange} placeholder="99" min="0" step="0.01" />
                      </div>
                    </div>
                    <div className="col-md-4">
                      <label className="form-label fw-semibold">Yearly Price ($)</label>
                      <div className="input-group">
                        <span className="input-group-text">$</span>
                        <input type="number" className="form-control" name="price_yearly" value={form.price_yearly} onChange={handleChange} placeholder="990" min="0" step="0.01" />
                      </div>
                    </div>
                    <div className="col-md-4">
                      <label className="form-label fw-semibold">Max Users</label>
                      <input type="number" className="form-control" name="max_users" value={form.max_users} onChange={handleChange} placeholder="-1 for unlimited" />
                      <div className="form-text">-1 = unlimited</div>
                    </div>
                    <div className="col-md-4">
                      <label className="form-label fw-semibold">Max Shipments / Month</label>
                      <input type="number" className="form-control" name="max_shipments" value={form.max_shipments} onChange={handleChange} placeholder="-1 for unlimited" />
                      <div className="form-text">-1 = unlimited</div>
                    </div>
                    <div className="col-12">
                      <label className="form-label fw-semibold">Features (comma-separated)</label>
                      <textarea
                        className="form-control"
                        name="features"
                        value={form.features}
                        onChange={handleChange}
                        rows={2}
                        placeholder="GPS Tracking, CSV Export, Priority Support"
                      />
                    </div>
                    <div className="col-12 d-flex gap-4">
                      <div className="form-check">
                        <input
                          type="checkbox"
                          className="form-check-input"
                          id="status"
                          name="status"
                          checked={form.status === 'active'}
                          onChange={(e) => setForm((prev) => ({ ...prev, status: e.target.checked ? 'active' : 'inactive' }))}
                        />
                        <label className="form-check-label fw-semibold" htmlFor="status">Active</label>
                      </div>
                    </div>
                  </div>
                </div>
                <div className="modal-footer">
                  <button type="button" className="btn btn-secondary" onClick={() => setModal(null)} disabled={saveMutation.isPending}>Cancel</button>
                  <button
                    type="button"
                    className="btn btn-primary"
                    onClick={() => saveMutation.mutate(form)}
                    disabled={saveMutation.isPending || !form.name || !form.price_monthly}
                  >
                    {saveMutation.isPending ? (
                      <><span className="spinner-border spinner-border-sm me-2" />Saving…</>
                    ) : (
                      <><i className="bi bi-check-circle me-2" />{modal === 'add' ? 'Create Tier' : 'Update Tier'}</>
                    )}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </>
      )}

      <ConfirmModal
        show={Boolean(deleteId)}
        title="Delete Pricing Tier"
        message={`Delete "${deleteName}"? Companies on this tier will not be affected immediately.`}
        onConfirm={() => deleteMutation.mutate(deleteId)}
        onCancel={() => setDeleteId(null)}
        loading={deleteMutation.isPending}
        variant="danger"
        confirmLabel="Delete Tier"
      />
    </div>
  );
}
