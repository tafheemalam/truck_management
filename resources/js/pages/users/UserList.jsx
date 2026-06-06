import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { userService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';
import ConfirmModal from '../../components/common/ConfirmModal';

function RoleBadge({ roleLevel, roleName }) {
  const colors = { 1: 'danger', 2: 'primary', 3: 'secondary' };
  const color  = colors[roleLevel] || 'secondary';
  return <span className={`badge text-bg-${color}`}>{roleName || `Level ${roleLevel}`}</span>;
}

function StatusBadge({ status }) {
  const active  = status === 'active' || status === 1;
  return (
    <span className={`badge text-bg-${active ? 'success' : 'warning'}`}>
      {active ? 'Active' : 'Inactive'}
    </span>
  );
}

export default function UserList() {
  const queryClient = useQueryClient();
  const [deleteId,  setDeleteId]  = useState(null);
  const [deleteName, setDeleteName] = useState('');

  const { data, isLoading, isError } = useQuery({
    queryKey: ['users'],
    queryFn:  () => userService.list(),
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => userService.delete(id),
    onSuccess: () => {
      toast.success('User deleted successfully');
      queryClient.invalidateQueries({ queryKey: ['users'] });
      setDeleteId(null);
    },
    onError: (err) => {
      toast.error(err.userMessage || 'Failed to delete user');
      setDeleteId(null);
    },
  });

  const users = data?.data || data?.users || [];

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-people me-2 text-primary" />
          Users
        </h1>
        <Link to="/users/new" className="btn btn-primary">
          <i className="bi bi-person-plus me-2" />
          Add User
        </Link>
      </div>

      <div className="content-card">
        {isLoading ? (
          <LoadingSpinner />
        ) : isError ? (
          <div className="alert alert-danger m-3">Failed to load users.</div>
        ) : (
          <div className="table-responsive">
            <table className="table table-hover mb-0">
              <thead className="table-light">
                <tr>
                  <th>Name</th>
                  <th>Email</th>
                  <th>Role</th>
                  <th>Status</th>
                  <th>Phone</th>
                  <th>Last Login</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {users.length === 0 ? (
                  <tr>
                    <td colSpan={7} className="text-center text-muted py-5">
                      <i className="bi bi-people fs-3 d-block mb-2" />
                      No users found
                    </td>
                  </tr>
                ) : (
                  users.map((u) => (
                    <tr key={u.id}>
                      <td>
                        <div className="d-flex align-items-center gap-2">
                          <div
                            style={{
                              width: 32, height: 32, borderRadius: '50%',
                              background: '#0d6efd20', color: '#0d6efd',
                              display: 'flex', alignItems: 'center',
                              justifyContent: 'center', fontWeight: 700,
                              fontSize: '0.8rem', flexShrink: 0,
                            }}
                          >
                            {(u.full_name || u.first_name || 'U').charAt(0).toUpperCase()}
                          </div>
                          <div>
                            <div className="fw-semibold" style={{ fontSize: '0.9rem' }}>
                              {u.full_name || `${u.first_name} ${u.last_name}`}
                            </div>
                          </div>
                        </div>
                      </td>
                      <td style={{ fontSize: '0.875rem' }}>{u.email}</td>
                      <td>
                        <RoleBadge roleLevel={u.role_level} roleName={u.role_name} />
                      </td>
                      <td><StatusBadge status={u.status} /></td>
                      <td style={{ fontSize: '0.875rem' }}>{u.phone || '—'}</td>
                      <td style={{ fontSize: '0.8rem', color: '#6c757d' }}>
                        {u.last_login ? new Date(u.last_login).toLocaleDateString() : 'Never'}
                      </td>
                      <td>
                        <div className="d-flex gap-1">
                          <Link
                            to={`/users/${u.id}/edit`}
                            className="btn btn-sm btn-outline-primary"
                            title="Edit"
                          >
                            <i className="bi bi-pencil" />
                          </Link>
                          <button
                            className="btn btn-sm btn-outline-danger"
                            title="Delete"
                            onClick={() => { setDeleteId(u.id); setDeleteName(u.full_name || u.email); }}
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

      <ConfirmModal
        show={Boolean(deleteId)}
        title="Delete User"
        message={`Are you sure you want to delete "${deleteName}"? This action cannot be undone.`}
        onConfirm={() => deleteMutation.mutate(deleteId)}
        onCancel={() => setDeleteId(null)}
        loading={deleteMutation.isPending}
        variant="danger"
        confirmLabel="Delete User"
      />
    </div>
  );
}
