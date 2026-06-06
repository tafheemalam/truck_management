import React, { useState, useEffect } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { roleService } from '../../api/client';
import { useAuth } from '../../contexts/AuthContext';
import LoadingSpinner from '../../components/common/LoadingSpinner';

const PERM_COLS = [
  { key: 'can_view',   label: 'View'   },
  { key: 'can_add',    label: 'Add'    },
  { key: 'can_edit',   label: 'Edit'   },
  { key: 'can_delete', label: 'Delete' },
  { key: 'can_export', label: 'Export' },
];

export default function RolePermissions() {
  const { id }      = useParams();
  const navigate    = useNavigate();
  const queryClient = useQueryClient();
  const { refreshUser } = useAuth();

  const [perms, setPerms] = useState({});

  const { data, isLoading, isError } = useQuery({
    queryKey: ['role-permissions', id],
    queryFn:  () => roleService.getPermissions(id),
  });

  useEffect(() => {
    if (data) {
      const menus = data.permissions || [];
      const map   = {};
      menus.forEach((m) => {
        map[m.menu_key] = {
          menu_id:    m.menu_id,
          menu_label: m.menu_name || m.menu_key,
          can_view:   Boolean(m.can_view),
          can_add:    Boolean(m.can_add),
          can_edit:   Boolean(m.can_edit),
          can_delete: Boolean(m.can_delete),
          can_export: Boolean(m.can_export),
        };
      });
      setPerms(map);
    }
  }, [data]);

  const mutation = useMutation({
    mutationFn: (payload) => roleService.savePermissions(id, payload),
    onSuccess: async () => {
      toast.success('Permissions saved — applying now…');
      queryClient.invalidateQueries({ queryKey: ['role-permissions', id] });
      await refreshUser(); // reload user.permissions so sidebar updates immediately
      toast.success('Permissions applied.');
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to save permissions'),
  });

  const handleToggle = (menuKey, permKey) => {
    setPerms((prev) => ({
      ...prev,
      [menuKey]: {
        ...prev[menuKey],
        [permKey]: !prev[menuKey][permKey],
      },
    }));
  };

  const handleCheckAll = () => {
    setPerms((prev) => {
      const next = { ...prev };
      Object.keys(next).forEach((key) => {
        PERM_COLS.forEach((c) => { next[key] = { ...next[key], [c.key]: true }; });
      });
      return next;
    });
  };

  const handleUncheckAll = () => {
    setPerms((prev) => {
      const next = { ...prev };
      Object.keys(next).forEach((key) => {
        PERM_COLS.forEach((c) => { next[key] = { ...next[key], [c.key]: false }; });
      });
      return next;
    });
  };

  const handleSave = () => {
    const payload = Object.values(perms).map((m) => ({
      menu_id:    m.menu_id,
      can_view:   m.can_view,
      can_add:    m.can_add,
      can_edit:   m.can_edit,
      can_delete: m.can_delete,
      can_export: m.can_export,
    }));
    mutation.mutate({ permissions: payload });
  };

  const role      = data?.role;
  const menuKeys  = Object.keys(perms);

  if (isLoading) return <LoadingSpinner fullPage />;

  if (isError) {
    return (
      <div className="alert alert-danger">
        Failed to load permissions.{' '}
        <button className="btn btn-sm btn-outline-danger ms-2" onClick={() => navigate('/roles')}>
          Back to Roles
        </button>
      </div>
    );
  }

  return (
    <div>
      <div className="page-header">
        <div>
          <h1 className="page-title">
            <i className="bi bi-shield-lock me-2 text-primary" />
            Permissions
            {role && <span className="ms-2 text-muted fw-normal">— {role.name}</span>}
          </h1>
          {role?.description && (
            <p className="text-muted mb-0 mt-1" style={{ fontSize: '0.875rem' }}>
              {role.description}
            </p>
          )}
        </div>
        <button className="btn btn-outline-secondary" onClick={() => navigate('/roles')}>
          <i className="bi bi-arrow-left me-2" />
          Back to Roles
        </button>
      </div>

      <div className="content-card">
        <div className="card-header-custom d-flex justify-content-between align-items-center">
          <span>
            <i className="bi bi-table me-2" />
            Permission Matrix
          </span>
          <div className="d-flex gap-2">
            <button className="btn btn-sm btn-outline-success" onClick={handleCheckAll}>
              <i className="bi bi-check2-all me-1" />
              Check All
            </button>
            <button className="btn btn-sm btn-outline-secondary" onClick={handleUncheckAll}>
              <i className="bi bi-x-square me-1" />
              Uncheck All
            </button>
          </div>
        </div>

        {menuKeys.length === 0 ? (
          <div className="p-4 text-center text-muted">
            <i className="bi bi-shield fs-3 d-block mb-2" />
            No menu items configured.
          </div>
        ) : (
          <div className="table-responsive">
            <table className="table table-hover mb-0 permission-table">
              <thead className="table-light">
                <tr>
                  <th className="text-start">Menu / Module</th>
                  {PERM_COLS.map((c) => (
                    <th key={c.key}>{c.label}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {menuKeys.map((menuKey) => {
                  const m = perms[menuKey];
                  return (
                    <tr key={menuKey}>
                      <td className="text-start">
                        <span className="fw-semibold" style={{ fontSize: '0.9rem' }}>
                          {m.menu_label || menuKey}
                        </span>
                        <small className="d-block text-muted" style={{ fontSize: '0.75rem' }}>
                          {menuKey}
                        </small>
                      </td>
                      {PERM_COLS.map((c) => (
                        <td key={c.key}>
                          <div className="form-check d-flex justify-content-center mb-0">
                            <input
                              type="checkbox"
                              className="form-check-input"
                              checked={Boolean(m[c.key])}
                              onChange={() => handleToggle(menuKey, c.key)}
                              title={`${c.label} - ${m.menu_label || menuKey}`}
                            />
                          </div>
                        </td>
                      ))}
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}

        <div className="p-3 border-top d-flex justify-content-end">
          <button
            className="btn btn-primary px-5"
            onClick={handleSave}
            disabled={mutation.isPending || menuKeys.length === 0}
          >
            {mutation.isPending ? (
              <>
                <span className="spinner-border spinner-border-sm me-2" />
                Saving…
              </>
            ) : (
              <>
                <i className="bi bi-check-circle me-2" />
                Save Permissions
              </>
            )}
          </button>
        </div>
      </div>
    </div>
  );
}
