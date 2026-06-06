import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { roleService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';
import ConfirmModal from '../../components/common/ConfirmModal';

const LEVEL_COLORS = { 1: 'danger', 2: 'primary', 3: 'secondary' };
const LEVEL_LABELS = { 1: 'Super Admin', 2: 'Admin', 3: 'User' };

export default function RoleList() {
  const queryClient = useQueryClient();

  const [showAddModal, setShowAddModal] = useState(false);
  const [deleteId,     setDeleteId]     = useState(null);
  const [deleteName,   setDeleteName]   = useState('');
  const [newRole,      setNewRole]      = useState({ name: '', description: '', level: 3 });

  const { data, isLoading, isError } = useQuery({
    queryKey: ['roles'],
    queryFn:  roleService.list,
  });

  const createMutation = useMutation({
    mutationFn: (data) => roleService.create(data),
    onSuccess: () => {
      toast.success('Role created successfully');
      queryClient.invalidateQueries({ queryKey: ['roles'] });
      setShowAddModal(false);
      setNewRole({ name: '', description: '', level: 3 });
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to create role'),
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => roleService.delete(id),
    onSuccess: () => {
      toast.success('Role deleted');
      queryClient.invalidateQueries({ queryKey: ['roles'] });
      setDeleteId(null);
    },
    onError: (err) => {
      toast.error(err.userMessage || 'Failed to delete role');
      setDeleteId(null);
    },
  });

  const roles = data?.data || data?.roles || [];

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-shield-check me-2 text-primary" />
          Roles &amp; Permissions
        </h1>
        <button className="btn btn-primary" onClick={() => setShowAddModal(true)}>
          <i className="bi bi-plus-lg me-2" />
          Add Role
        </button>
      </div>

      <div className="content-card">
        {isLoading ? (
          <LoadingSpinner />
        ) : isError ? (
          <div className="alert alert-danger m-3">Failed to load roles.</div>
        ) : (
          <div className="table-responsive">
            <table className="table table-hover mb-0">
              <thead className="table-light">
                <tr>
                  <th>Role Name</th>
                  <th>Level</th>
                  <th>Description</th>
                  <th>Type</th>
                  <th>Users</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {roles.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="text-center text-muted py-5">
                      <i className="bi bi-shield fs-3 d-block mb-2" />
                      No roles found
                    </td>
                  </tr>
                ) : (
                  roles.map((r) => (
                    <tr key={r.id}>
                      <td className="fw-semibold">{r.name}</td>
                      <td>
                        <span className={`badge text-bg-${LEVEL_COLORS[r.level] || 'secondary'}`}>
                          {LEVEL_LABELS[r.level] || `Level ${r.level}`}
                        </span>
                      </td>
                      <td style={{ fontSize: '0.875rem', color: '#6c757d' }}>
                        {r.description || '—'}
                      </td>
                      <td>
                        {r.is_system ? (
                          <span className="badge text-bg-warning">System</span>
                        ) : (
                          <span className="badge text-bg-light text-dark border">Custom</span>
                        )}
                      </td>
                      <td>
                        <span className="badge text-bg-light text-dark border">
                          {r.users_count ?? r.user_count ?? 0} users
                        </span>
                      </td>
                      <td>
                        <div className="d-flex gap-1">
                          <Link
                            to={`/roles/${r.id}/permissions`}
                            className="btn btn-sm btn-outline-primary"
                            title="Manage Permissions"
                          >
                            <i className="bi bi-shield-lock me-1" />
                            Permissions
                          </Link>
                          {!r.is_system && (
                            <button
                              className="btn btn-sm btn-outline-danger"
                              title="Delete"
                              onClick={() => { setDeleteId(r.id); setDeleteName(r.name); }}
                            >
                              <i className="bi bi-trash" />
                            </button>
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

      {/* Add Role Modal */}
      {showAddModal && (
        <>
          <div className="modal-backdrop fade show" style={{ zIndex: 1050 }} onClick={() => setShowAddModal(false)} />
          <div className="modal fade show d-block" style={{ zIndex: 1055 }} tabIndex="-1">
            <div className="modal-dialog modal-dialog-centered">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title">
                    <i className="bi bi-plus-circle me-2" />
                    Add New Role
                  </h5>
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setShowAddModal(false)}
                    disabled={createMutation.isPending}
                  />
                </div>
                <div className="modal-body">
                  <div className="mb-3">
                    <label className="form-label fw-semibold">
                      Role Name <span className="text-danger">*</span>
                    </label>
                    <input
                      type="text"
                      className="form-control"
                      value={newRole.name}
                      onChange={(e) => setNewRole((p) => ({ ...p, name: e.target.value }))}
                      placeholder="e.g. Dispatcher, Viewer"
                      autoFocus
                    />
                  </div>
                  <div className="mb-3">
                    <label className="form-label fw-semibold">Level</label>
                    <select
                      className="form-select"
                      value={newRole.level}
                      onChange={(e) => setNewRole((p) => ({ ...p, level: Number(e.target.value) }))}
                    >
                      <option value={2}>Admin (Level 2)</option>
                      <option value={3}>User (Level 3)</option>
                    </select>
                  </div>
                  <div className="mb-3">
                    <label className="form-label fw-semibold">Description</label>
                    <textarea
                      className="form-control"
                      value={newRole.description}
                      onChange={(e) => setNewRole((p) => ({ ...p, description: e.target.value }))}
                      rows={3}
                      placeholder="Describe what this role can do…"
                    />
                  </div>
                </div>
                <div className="modal-footer">
                  <button
                    type="button"
                    className="btn btn-secondary"
                    onClick={() => setShowAddModal(false)}
                    disabled={createMutation.isPending}
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    className="btn btn-primary"
                    onClick={() => createMutation.mutate(newRole)}
                    disabled={createMutation.isPending || !newRole.name.trim()}
                  >
                    {createMutation.isPending ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" />
                        Creating…
                      </>
                    ) : (
                      <>
                        <i className="bi bi-check-circle me-2" />
                        Create Role
                      </>
                    )}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </>
      )}

      {/* Delete confirm */}
      <ConfirmModal
        show={Boolean(deleteId)}
        title="Delete Role"
        message={`Are you sure you want to delete the role "${deleteName}"? Users assigned this role may lose access.`}
        onConfirm={() => deleteMutation.mutate(deleteId)}
        onCancel={() => setDeleteId(null)}
        loading={deleteMutation.isPending}
        variant="danger"
        confirmLabel="Delete Role"
      />
    </div>
  );
}
