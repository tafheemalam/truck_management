import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { saService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';
import ConfirmModal from '../../components/common/ConfirmModal';

const EMPTY_DISCOUNT = {
  code:       '',
  type:       'percentage',
  value:      '',
  valid_from: '',
  valid_to:   '',
  max_uses:   '',
  is_active:  true,
  description: '',
};

export default function Discounts() {
  const queryClient = useQueryClient();

  const [modal,       setModal]       = useState(null);
  const [form,        setForm]        = useState(EMPTY_DISCOUNT);
  const [deleteId,    setDeleteId]    = useState(null);
  const [deleteCode,  setDeleteCode]  = useState('');

  const { data, isLoading, isError } = useQuery({
    queryKey: ['sa-discounts'],
    queryFn:  () => saService.getDiscounts(),
  });

  const saveMutation = useMutation({
    mutationFn: (formData) => {
      const isEdit = modal && modal !== 'add';
      const payload = {
        code:           formData.code,
        description:    formData.description,
        discount_type:  formData.type,
        discount_value: formData.value,
        valid_from:     formData.valid_from  || null,
        valid_to:       formData.valid_to    || null,
        max_uses:       formData.max_uses    || null,
        status:         formData.is_active   ? 'active' : 'inactive',
      };
      return saService.saveDiscount(isEdit ? modal.id : null, payload);
    },
    onSuccess: () => {
      toast.success(modal === 'add' ? 'Discount created' : 'Discount updated');
      queryClient.invalidateQueries({ queryKey: ['sa-discounts'] });
      setModal(null);
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to save'),
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => saService.deleteDiscount(id),
    onSuccess: () => {
      toast.success('Discount deleted');
      queryClient.invalidateQueries({ queryKey: ['sa-discounts'] });
      setDeleteId(null);
    },
    onError: (err) => {
      toast.error(err.userMessage || 'Delete failed');
      setDeleteId(null);
    },
  });

  const toggleMutation = useMutation({
    mutationFn: ({ id, status }) => saService.saveDiscount(id, { status: status === 'active' ? 'inactive' : 'active' }),
    onSuccess: (_, vars) => {
      toast.success(vars.status === 'active' ? 'Discount deactivated' : 'Discount activated');
      queryClient.invalidateQueries({ queryKey: ['sa-discounts'] });
    },
    onError: (err) => toast.error(err.userMessage || 'Toggle failed'),
  });

  const openAdd = () => {
    setForm(EMPTY_DISCOUNT);
    setModal('add');
  };

  const openEdit = (d) => {
    setForm({
      code:        d.code           || '',
      type:        d.discount_type  || 'percentage',
      value:       d.discount_value ?? '',
      valid_from:  d.valid_from     ? d.valid_from.split('T')[0] : '',
      valid_to:    d.valid_to       ? d.valid_to.split('T')[0]   : '',
      max_uses:    d.max_uses       ?? '',
      is_active:   d.status         === 'active',
      description: d.description    || '',
    });
    setModal(d);
  };

  const handleChange = (e) => {
    const { name, value, type, checked } = e.target;
    setForm((prev) => ({ ...prev, [name]: type === 'checkbox' ? checked : value }));
  };

  const discounts = data?.data || data?.discounts || data || [];
  if (Array.isArray(data)) {
    // already handled
  }

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-tag me-2 text-primary" />
          Discount Tokens
        </h1>
        <button className="btn btn-primary" onClick={openAdd}>
          <i className="bi bi-plus-lg me-2" />
          Add Discount
        </button>
      </div>

      <div className="content-card">
        {isLoading ? (
          <LoadingSpinner />
        ) : isError ? (
          <div className="alert alert-danger m-3">Failed to load discounts.</div>
        ) : (
          <div className="table-responsive">
            <table className="table table-hover mb-0" style={{ fontSize: '0.875rem' }}>
              <thead className="table-light">
                <tr>
                  <th>Code</th>
                  <th>Type</th>
                  <th>Value</th>
                  <th>Valid From</th>
                  <th>Valid To</th>
                  <th>Uses</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {discounts.length === 0 ? (
                  <tr>
                    <td colSpan={8} className="text-center text-muted py-5">
                      <i className="bi bi-tag fs-3 d-block mb-2" />
                      No discount codes found
                    </td>
                  </tr>
                ) : (
                  discounts.map((d) => (
                    <tr key={d.id}>
                      <td>
                        <code className="bg-light px-2 py-1 rounded border" style={{ fontSize: '0.9rem', fontWeight: 700 }}>
                          {d.code}
                        </code>
                      </td>
                      <td>
                        <span className={`badge text-bg-${d.discount_type === 'percentage' ? 'primary' : 'info'}`}>
                          {d.discount_type === 'percentage' ? 'Percentage' : 'Fixed'}
                        </span>
                      </td>
                      <td className="fw-semibold">
                        {d.discount_type === 'percentage' ? `${d.discount_value}%` : `$${Number(d.discount_value).toFixed(2)}`}
                      </td>
                      <td>{d.valid_from ? new Date(d.valid_from).toLocaleDateString() : '—'}</td>
                      <td>{d.valid_to ? new Date(d.valid_to).toLocaleDateString() : '—'}</td>
                      <td>
                        <span className="text-muted">
                          {d.uses_count ?? d.uses ?? 0}
                          {d.max_uses ? ` / ${d.max_uses}` : ' / ∞'}
                        </span>
                      </td>
                      <td>
                        <span className={`badge text-bg-${d.status === 'active' ? 'success' : 'secondary'}`}>
                          {d.status === 'active' ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                      <td>
                        <div className="d-flex gap-1">
                          <button
                            className="btn btn-sm btn-outline-primary"
                            onClick={() => openEdit(d)}
                            title="Edit"
                          >
                            <i className="bi bi-pencil" />
                          </button>
                          <button
                            className={`btn btn-sm ${d.status === 'active' ? 'btn-outline-warning' : 'btn-outline-success'}`}
                            onClick={() => toggleMutation.mutate({ id: d.id, status: d.status })}
                            disabled={toggleMutation.isPending}
                            title={d.status === 'active' ? 'Deactivate' : 'Activate'}
                          >
                            <i className={`bi ${d.status === 'active' ? 'bi-toggle-on' : 'bi-toggle-off'}`} />
                          </button>
                          <button
                            className="btn btn-sm btn-outline-danger"
                            onClick={() => { setDeleteId(d.id); setDeleteCode(d.code); }}
                            title="Delete"
                          >
                            <i className="bi bi-trash" />
                          </button>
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

      {/* Add/Edit Modal */}
      {modal !== null && (
        <>
          <div
            className="modal-backdrop fade show"
            style={{ zIndex: 1050 }}
            onClick={() => !saveMutation.isPending && setModal(null)}
          />
          <div className="modal fade show d-block" style={{ zIndex: 1055 }} tabIndex="-1">
            <div className="modal-dialog modal-dialog-centered">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title">
                    {modal === 'add' ? (
                      <><i className="bi bi-plus-circle me-2" />Add Discount Code</>
                    ) : (
                      <><i className="bi bi-pencil me-2" />Edit — {modal.code}</>
                    )}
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
                    <div className="col-md-7">
                      <label className="form-label fw-semibold">
                        Discount Code <span className="text-danger">*</span>
                      </label>
                      <input
                        type="text"
                        className="form-control text-uppercase"
                        name="code"
                        value={form.code}
                        onChange={(e) => setForm((p) => ({ ...p, code: e.target.value.toUpperCase() }))}
                        placeholder="SUMMER25"
                        style={{ fontFamily: 'monospace', fontWeight: 700 }}
                      />
                    </div>
                    <div className="col-md-5">
                      <label className="form-label fw-semibold">Type</label>
                      <select className="form-select" name="type" value={form.type} onChange={handleChange}>
                        <option value="percentage">Percentage (%)</option>
                        <option value="fixed">Fixed ($)</option>
                      </select>
                    </div>
                    <div className="col-md-6">
                      <label className="form-label fw-semibold">
                        Value <span className="text-danger">*</span>
                      </label>
                      <div className="input-group">
                        {form.type === 'fixed' && <span className="input-group-text">$</span>}
                        <input
                          type="number"
                          className="form-control"
                          name="value"
                          value={form.value}
                          onChange={handleChange}
                          placeholder={form.type === 'percentage' ? '25' : '50.00'}
                          min="0"
                          max={form.type === 'percentage' ? '100' : undefined}
                          step="0.01"
                        />
                        {form.type === 'percentage' && <span className="input-group-text">%</span>}
                      </div>
                    </div>
                    <div className="col-md-6">
                      <label className="form-label fw-semibold">Max Uses</label>
                      <input
                        type="number"
                        className="form-control"
                        name="max_uses"
                        value={form.max_uses}
                        onChange={handleChange}
                        placeholder="Leave blank for unlimited"
                        min="1"
                      />
                    </div>
                    <div className="col-md-6">
                      <label className="form-label fw-semibold">Valid From</label>
                      <input type="date" className="form-control" name="valid_from" value={form.valid_from} onChange={handleChange} />
                    </div>
                    <div className="col-md-6">
                      <label className="form-label fw-semibold">Valid To</label>
                      <input type="date" className="form-control" name="valid_to" value={form.valid_to} onChange={handleChange} />
                    </div>
                    <div className="col-12">
                      <label className="form-label fw-semibold">Description</label>
                      <input type="text" className="form-control" name="description" value={form.description} onChange={handleChange} placeholder="Internal notes about this discount" />
                    </div>
                    <div className="col-12">
                      <div className="form-check">
                        <input
                          type="checkbox"
                          className="form-check-input"
                          id="disc_is_active"
                          name="is_active"
                          checked={form.is_active}
                          onChange={handleChange}
                        />
                        <label className="form-check-label fw-semibold" htmlFor="disc_is_active">
                          Active (available for use)
                        </label>
                      </div>
                    </div>
                  </div>
                </div>
                <div className="modal-footer">
                  <button
                    type="button"
                    className="btn btn-secondary"
                    onClick={() => setModal(null)}
                    disabled={saveMutation.isPending}
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    className="btn btn-primary"
                    onClick={() => saveMutation.mutate(form)}
                    disabled={saveMutation.isPending || !form.code || !form.value}
                  >
                    {saveMutation.isPending ? (
                      <><span className="spinner-border spinner-border-sm me-2" />Saving…</>
                    ) : (
                      <><i className="bi bi-check-circle me-2" />{modal === 'add' ? 'Create Discount' : 'Update Discount'}</>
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
        title="Delete Discount Code"
        message={`Are you sure you want to delete the discount code "${deleteCode}"?`}
        onConfirm={() => deleteMutation.mutate(deleteId)}
        onCancel={() => setDeleteId(null)}
        loading={deleteMutation.isPending}
        variant="danger"
        confirmLabel="Delete"
      />
    </div>
  );
}
