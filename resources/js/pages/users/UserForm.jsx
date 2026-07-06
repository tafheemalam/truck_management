import React, { useState, useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { userService, roleService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';

const EMPTY_FORM = {
  first_name: '',
  last_name:  '',
  email:      '',
  phone:      '',
  role_id:    '',
  status:     'active',
  password:   '',
};

function checkPassword(pwd) {
  return {
    length:  pwd.length >= 8,
    upper:   /[A-Z]/.test(pwd),
    special: /[^A-Za-z0-9]/.test(pwd),
  };
}

function strengthLevel(checks) {
  const met = Object.values(checks).filter(Boolean).length;
  if (met <= 1) return { score: 33, label: 'Weak',   color: 'danger'  };
  if (met === 2) return { score: 66, label: 'Fair',   color: 'warning' };
  return              { score: 100, label: 'Strong', color: 'success' };
}

export default function UserForm() {
  const { id }      = useParams();
  const navigate    = useNavigate();
  const queryClient = useQueryClient();
  const isEdit      = Boolean(id);

  const [form,            setForm]            = useState(EMPTY_FORM);
  const [confirmPassword, setConfirmPassword] = useState('');
  const [showPass,        setShowPass]        = useState(false);
  const [showConfirm,     setShowConfirm]     = useState(false);

  const { data: userData, isLoading: userLoading } = useQuery({
    queryKey: ['user', id],
    queryFn:  () => userService.list().then((d) => {
      const list = d?.data || d?.users || [];
      return list.find((u) => String(u.id) === String(id));
    }),
    enabled: isEdit,
  });

  const { data: rolesData } = useQuery({
    queryKey: ['roles'],
    queryFn:  () => roleService.list(),
  });
  const roles = rolesData?.data || rolesData?.roles || [];

  useEffect(() => {
    if (userData) {
      setForm({
        first_name: userData.first_name || '',
        last_name:  userData.last_name  || '',
        email:      userData.email      || '',
        phone:      userData.phone      || '',
        role_id:    userData.role_id    || '',
        status:     userData.status     || 'active',
        password:   '',
      });
      setConfirmPassword('');
    }
  }, [userData]);

  const handleChange = (e) => {
    const { name, value } = e.target;
    setForm((prev) => ({ ...prev, [name]: value }));
  };

  const mutation = useMutation({
    mutationFn: (data) => {
      const payload = { ...data };
      if (isEdit && !payload.password) delete payload.password;
      return isEdit ? userService.update(id, payload) : userService.create(payload);
    },
    onSuccess: () => {
      toast.success(isEdit ? 'User updated successfully' : 'User created successfully');
      queryClient.invalidateQueries({ queryKey: ['users'] });
      navigate('/users');
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to save user'),
  });

  const handleSubmit = (e) => {
    e.preventDefault();

    const settingPassword = !isEdit || form.password.length > 0;

    if (settingPassword) {
      if (!form.password) {
        toast.error('Password is required.');
        return;
      }
      const checks = checkPassword(form.password);
      if (!checks.length) {
        toast.error('Password must be at least 8 characters.');
        return;
      }
      if (!checks.upper) {
        toast.error('Password must contain at least one capital letter.');
        return;
      }
      if (!checks.special) {
        toast.error('Password must contain at least one special character.');
        return;
      }
      if (form.password !== confirmPassword) {
        toast.error('Passwords do not match.');
        return;
      }
    }

    mutation.mutate(form);
  };

  if (isEdit && userLoading) return <LoadingSpinner fullPage />;

  const showPasswordSection = !isEdit || form.password.length > 0 || confirmPassword.length > 0;
  const pwdChecks   = checkPassword(form.password);
  const strength    = form.password.length > 0 ? strengthLevel(pwdChecks) : null;
  const confirmMismatch = confirmPassword.length > 0 && form.password !== confirmPassword;

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className={`bi ${isEdit ? 'bi-person-gear' : 'bi-person-plus'} me-2 text-primary`} />
          {isEdit ? 'Edit User' : 'Add User'}
        </h1>
        <button className="btn btn-outline-secondary" onClick={() => navigate('/users')}>
          <i className="bi bi-arrow-left me-2" />
          Cancel
        </button>
      </div>

      <div className="row justify-content-center">
        <div className="col-lg-7">
          <div className="content-card">
            <div className="card-header-custom">
              <i className="bi bi-person-fill" />
              User Information
            </div>
            <div className="p-4">
              <form onSubmit={handleSubmit} noValidate>
                <div className="row g-3">
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">
                      First Name <span className="text-danger">*</span>
                    </label>
                    <input
                      type="text"
                      className="form-control"
                      name="first_name"
                      value={form.first_name}
                      onChange={handleChange}
                      placeholder="John"
                      required
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">
                      Last Name <span className="text-danger">*</span>
                    </label>
                    <input
                      type="text"
                      className="form-control"
                      name="last_name"
                      value={form.last_name}
                      onChange={handleChange}
                      placeholder="Doe"
                      required
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">
                      Email Address <span className="text-danger">*</span>
                    </label>
                    <input
                      type="email"
                      className="form-control"
                      name="email"
                      value={form.email}
                      onChange={handleChange}
                      placeholder="john@company.com"
                      required
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Phone</label>
                    <input
                      type="tel"
                      className="form-control"
                      name="phone"
                      value={form.phone}
                      onChange={handleChange}
                      placeholder="+1 (555) 000-0000"
                    />
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">
                      Role <span className="text-danger">*</span>
                    </label>
                    <select
                      className="form-select"
                      name="role_id"
                      value={form.role_id}
                      onChange={handleChange}
                      required
                    >
                      <option value="">Select a role…</option>
                      {roles.map((r) => (
                        <option key={r.id} value={r.id}>{r.name}</option>
                      ))}
                    </select>
                  </div>
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">Status</label>
                    <select
                      className="form-select"
                      name="status"
                      value={form.status}
                      onChange={handleChange}
                    >
                      <option value="active">Active</option>
                      <option value="inactive">Inactive</option>
                    </select>
                  </div>

                  {/* Password */}
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">
                      Password {!isEdit && <span className="text-danger">*</span>}
                      {isEdit && <span className="text-muted ms-1" style={{ fontSize: '0.8rem' }}>(leave blank to keep current)</span>}
                    </label>
                    <div className="input-group">
                      <input
                        type={showPass ? 'text' : 'password'}
                        className="form-control"
                        name="password"
                        value={form.password}
                        onChange={handleChange}
                        placeholder={isEdit ? 'Leave blank to keep current' : 'Set a secure password'}
                        required={!isEdit}
                      />
                      <button
                        type="button"
                        className="btn btn-outline-secondary"
                        onClick={() => setShowPass((v) => !v)}
                        tabIndex={-1}
                      >
                        <i className={`bi ${showPass ? 'bi-eye-slash' : 'bi-eye'}`} />
                      </button>
                    </div>

                    {/* Strength bar */}
                    {strength && (
                      <div className="mt-2">
                        <div className="d-flex justify-content-between align-items-center mb-1">
                          <span style={{ fontSize: '0.75rem' }} className="text-muted">Strength</span>
                          <span style={{ fontSize: '0.75rem' }} className={`fw-semibold text-${strength.color}`}>{strength.label}</span>
                        </div>
                        <div className="progress" style={{ height: 5 }}>
                          <div
                            className={`progress-bar bg-${strength.color}`}
                            style={{ width: `${strength.score}%`, transition: 'width 0.3s' }}
                          />
                        </div>
                      </div>
                    )}
                  </div>

                  {/* Confirm Password */}
                  <div className="col-md-6">
                    <label className="form-label fw-semibold">
                      Confirm Password {!isEdit && <span className="text-danger">*</span>}
                    </label>
                    <div className="input-group">
                      <input
                        type={showConfirm ? 'text' : 'password'}
                        className={`form-control ${confirmMismatch ? 'is-invalid' : confirmPassword.length > 0 && !confirmMismatch ? 'is-valid' : ''}`}
                        value={confirmPassword}
                        onChange={(e) => setConfirmPassword(e.target.value)}
                        placeholder="Re-enter password"
                        required={!isEdit}
                        disabled={!isEdit && form.password.length === 0}
                      />
                      <button
                        type="button"
                        className="btn btn-outline-secondary"
                        onClick={() => setShowConfirm((v) => !v)}
                        tabIndex={-1}
                      >
                        <i className={`bi ${showConfirm ? 'bi-eye-slash' : 'bi-eye'}`} />
                      </button>
                      {confirmMismatch && (
                        <div className="invalid-feedback">Passwords do not match.</div>
                      )}
                    </div>
                  </div>

                  {/* Password policy checklist */}
                  {form.password.length > 0 && (
                    <div className="col-12">
                      <div className="d-flex flex-wrap gap-3" style={{ fontSize: '0.8rem' }}>
                        <span className={pwdChecks.length ? 'text-success' : 'text-muted'}>
                          <i className={`bi ${pwdChecks.length ? 'bi-check-circle-fill' : 'bi-circle'} me-1`} />
                          8+ characters
                        </span>
                        <span className={pwdChecks.upper ? 'text-success' : 'text-muted'}>
                          <i className={`bi ${pwdChecks.upper ? 'bi-check-circle-fill' : 'bi-circle'} me-1`} />
                          1 capital letter
                        </span>
                        <span className={pwdChecks.special ? 'text-success' : 'text-muted'}>
                          <i className={`bi ${pwdChecks.special ? 'bi-check-circle-fill' : 'bi-circle'} me-1`} />
                          1 special character
                        </span>
                      </div>
                    </div>
                  )}

                  <div className="col-12 d-flex gap-2 justify-content-end mt-2">
                    <button
                      type="button"
                      className="btn btn-outline-secondary"
                      onClick={() => navigate('/users')}
                      disabled={mutation.isPending}
                    >
                      Cancel
                    </button>
                    <button
                      type="submit"
                      className="btn btn-primary px-4"
                      disabled={mutation.isPending}
                    >
                      {mutation.isPending ? (
                        <>
                          <span className="spinner-border spinner-border-sm me-2" />
                          Saving…
                        </>
                      ) : (
                        <>
                          <i className={`bi ${isEdit ? 'bi-check-circle' : 'bi-person-plus'} me-2`} />
                          {isEdit ? 'Update User' : 'Create User'}
                        </>
                      )}
                    </button>
                  </div>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
