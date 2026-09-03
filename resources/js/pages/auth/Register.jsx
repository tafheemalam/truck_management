import React, { useState, useEffect } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { publicService } from '../../api/client';
import CargoBrandLogo from '../../components/common/CargoBrandLogo';

const PAYMENT_OPTIONS = [
  { value: 'trial', label: 'Start Free Trial', icon: 'bi-gift', desc: '14 days free, no card required' },
  { value: 'paid',  label: 'Pay Now',          icon: 'bi-credit-card', desc: 'Activate immediately' },
];

export default function Register() {
  const navigate = useNavigate();

  // Form state
  const [form, setForm] = useState({
    company_name:          '',
    contact_name:          '',
    email:                 '',
    password:              '',
    password_confirmation: '',
    phone:                 '',
    address:               '',
    message:               '',
    pricing_tier_id:       '',
    payment_option:        'trial',
  });
  const [showPassword, setShowPassword] = useState(false);
  const [loading,    setLoading]    = useState(false);
  const [error,      setError]      = useState('');
  const [emailError, setEmailError] = useState('');
  const [showPlanModal, setShowPlanModal] = useState(false);
  const [selectedPlan,  setSelectedPlan]  = useState(null);

  // Fetch pricing tiers
  const { data: tiersData, isLoading: tiersLoading } = useQuery({
    queryKey: ['public-pricing-tiers'],
    queryFn:  publicService.getPricingTiers,
    retry:    1,
  });
  const tiers = tiersData?.data || tiersData || [];

  const handleChange = (e) => {
    const { name, value } = e.target;
    if (name === 'email') setEmailError('');
    setForm((prev) => ({ ...prev, [name]: value }));
  };

  const handleEmailBlur = async (e) => {
    const email = e.target.value.trim();
    if (!email || !/\S+@\S+\.\S+/.test(email)) return;
    try {
      const { taken } = await publicService.checkEmail(email);
      if (taken) {
        const msg = 'An account with this email already exists.';
        setEmailError(msg);
        toast.error(msg);
      }
    } catch {
      // ignore — full server check on submit
    }
  };

  const handleSelectPlan = (tier) => {
    setSelectedPlan(tier);
    setForm((prev) => ({ ...prev, pricing_tier_id: tier.id }));
    setShowPlanModal(false);
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    if (emailError) {
      toast.error(emailError);
      return;
    }
    if (!form.company_name || !form.contact_name || !form.email || !form.password) {
      const msg = 'Please fill in all required fields.';
      setError(msg); toast.error(msg);
      return;
    }
    if (form.password.length < 8) {
      const msg = 'Password must be at least 8 characters.';
      setError(msg); toast.error(msg);
      return;
    }
    if (form.password !== form.password_confirmation) {
      const msg = 'Passwords do not match.';
      setError(msg); toast.error(msg);
      return;
    }
    setLoading(true);
    try {
      const result = await publicService.register({
        ...form,
        payment_type:    form.payment_option,
        selected_plan_id: form.pricing_tier_id || undefined,
      });
      toast.success('Account created! You can log in now.');
      const slug = result?.data?.company_slug;
      if (slug) {
        window.location.href = `/${slug}/login`;
      } else {
        navigate('/login');
      }
    } catch (err) {
      const msg = err.userMessage || 'Registration failed. Please try again.';
      setError(msg);
      toast.error(msg);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="register-page">
      <div className="register-card">
        {/* Header */}
        <div className="register-card-header">
          <div className="d-flex justify-content-center mb-2">
            <CargoBrandLogo size="lg" theme="dark" />
          </div>
          <h3 className="mt-2 mb-1 fw-bold">Request Access</h3>
          <p className="mb-0 opacity-75">Fill out the form below and we'll get you set up</p>
        </div>

        <div className="register-card-body">
          {error && (
            <div className="alert alert-danger d-flex align-items-center gap-2">
              <i className="bi bi-exclamation-triangle-fill" />
              <span>{error}</span>
            </div>
          )}

          <form onSubmit={handleSubmit} noValidate>
            <div className="row g-4">
              {/* Left column: Company info */}
              <div className="col-md-6">
                <h6 className="fw-bold text-muted text-uppercase mb-3" style={{ fontSize: '0.75rem', letterSpacing: '0.08em' }}>
                  Company Information
                </h6>

                <div className="mb-3">
                  <label className="form-label fw-semibold">
                    Company Name <span className="text-danger">*</span>
                  </label>
                  <input
                    type="text"
                    className="form-control"
                    name="company_name"
                    value={form.company_name}
                    onChange={handleChange}
                    placeholder="Acme Trucking LLC"
                    required
                  />
                </div>

                <div className="mb-3">
                  <label className="form-label fw-semibold">
                    Contact Name <span className="text-danger">*</span>
                  </label>
                  <input
                    type="text"
                    className="form-control"
                    name="contact_name"
                    value={form.contact_name}
                    onChange={handleChange}
                    placeholder="John Doe"
                    required
                  />
                </div>

                <div className="mb-3">
                  <label className="form-label fw-semibold">
                    Email Address <span className="text-danger">*</span>
                  </label>
                  <input
                    type="email"
                    className={`form-control ${emailError ? 'is-invalid' : ''}`}
                    name="email"
                    value={form.email}
                    onChange={handleChange}
                    onBlur={handleEmailBlur}
                    placeholder="john@acmetrucking.com"
                    required
                  />
                  {emailError && (
                    <div className="invalid-feedback">{emailError}</div>
                  )}
                </div>

                <div className="mb-3">
                  <label className="form-label fw-semibold">
                    Password <span className="text-danger">*</span>
                  </label>
                  <div className="input-group">
                    <input
                      type={showPassword ? 'text' : 'password'}
                      className="form-control"
                      name="password"
                      value={form.password}
                      onChange={handleChange}
                      placeholder="Min. 8 characters"
                      required
                    />
                    <button
                      type="button"
                      className="btn btn-outline-secondary"
                      onClick={() => setShowPassword((v) => !v)}
                      tabIndex={-1}
                    >
                      <i className={`bi ${showPassword ? 'bi-eye-slash' : 'bi-eye'}`} />
                    </button>
                  </div>
                </div>

                <div className="mb-3">
                  <label className="form-label fw-semibold">
                    Confirm Password <span className="text-danger">*</span>
                  </label>
                  <input
                    type={showPassword ? 'text' : 'password'}
                    className="form-control"
                    name="password_confirmation"
                    value={form.password_confirmation}
                    onChange={handleChange}
                    placeholder="Re-enter your password"
                    required
                  />
                </div>

                <div className="mb-3">
                  <label className="form-label fw-semibold">Phone Number</label>
                  <input
                    type="tel"
                    className="form-control"
                    name="phone"
                    value={form.phone}
                    onChange={handleChange}
                    placeholder="+1 (555) 000-0000"
                  />
                </div>

                <div className="mb-3">
                  <label className="form-label fw-semibold">Business Address</label>
                  <textarea
                    className="form-control"
                    name="address"
                    value={form.address}
                    onChange={handleChange}
                    rows={2}
                    placeholder="123 Main St, City, State, ZIP"
                  />
                </div>

                <div className="mb-3">
                  <label className="form-label fw-semibold">Additional Notes</label>
                  <textarea
                    className="form-control"
                    name="message"
                    value={form.message}
                    onChange={handleChange}
                    rows={3}
                    placeholder="Tell us about your operation, number of trucks, etc."
                  />
                </div>
              </div>

              {/* Right column: Plan + payment */}
              <div className="col-md-6">
                <h6 className="fw-bold text-muted text-uppercase mb-3" style={{ fontSize: '0.75rem', letterSpacing: '0.08em' }}>
                  Plan Selection
                </h6>

                <div className="mb-4">
                  {selectedPlan ? (
                    <div className="plan-card selected mb-2">
                      <div className="d-flex justify-content-between align-items-start">
                        <div>
                          <h6 className="fw-bold mb-1">{selectedPlan.name}</h6>
                          <p className="text-muted mb-2" style={{ fontSize: '0.875rem' }}>
                            {selectedPlan.description}
                          </p>
                          <span className="plan-price">
                            <sup>$</sup>
                            {selectedPlan.price_monthly}
                            <sub>/mo</sub>
                          </span>
                        </div>
                        <i className="bi bi-check-circle-fill text-primary fs-4" />
                      </div>
                    </div>
                  ) : (
                    <div
                      className="border rounded-3 p-4 text-center text-muted"
                      style={{ borderStyle: 'dashed !important', cursor: 'pointer' }}
                      onClick={() => setShowPlanModal(true)}
                    >
                      <i className="bi bi-box-seam fs-2 d-block mb-2" />
                      No plan selected
                    </div>
                  )}

                  <button
                    type="button"
                    className="btn btn-outline-primary w-100"
                    onClick={() => setShowPlanModal(true)}
                  >
                    <i className="bi bi-grid me-2" />
                    {selectedPlan ? 'Change Plan' : 'Choose a Plan'}
                  </button>
                </div>

                <h6 className="fw-bold text-muted text-uppercase mb-3" style={{ fontSize: '0.75rem', letterSpacing: '0.08em' }}>
                  Payment Option
                </h6>

                <div className="d-flex flex-column gap-2 mb-4">
                  {PAYMENT_OPTIONS.map((opt) => (
                    <label
                      key={opt.value}
                      className={`d-flex align-items-center gap-3 p-3 rounded-3 border cursor-pointer ${
                        form.payment_option === opt.value
                          ? 'border-primary bg-primary bg-opacity-10'
                          : ''
                      }`}
                      style={{ cursor: 'pointer' }}
                    >
                      <input
                        type="radio"
                        name="payment_option"
                        value={opt.value}
                        checked={form.payment_option === opt.value}
                        onChange={handleChange}
                        className="form-check-input mt-0"
                      />
                      <i className={`bi ${opt.icon} fs-5 text-primary`} />
                      <div>
                        <div className="fw-semibold">{opt.label}</div>
                        <small className="text-muted">{opt.desc}</small>
                      </div>
                    </label>
                  ))}
                </div>

                {form.payment_option === 'trial' && (
                  <div className="alert alert-info d-flex gap-2 align-items-start">
                    <i className="bi bi-info-circle-fill flex-shrink-0 mt-1" />
                    <small>
                      Your free trial lasts 14 days. Your account will be activated immediately —
                      no approval needed, no credit card required.
                    </small>
                  </div>
                )}

                {form.payment_option === 'paid' && (
                  <div className="alert alert-success d-flex gap-2 align-items-start">
                    <i className="bi bi-shield-check flex-shrink-0 mt-1" />
                    <small>
                      After approval, we'll send a payment link. Your account will activate
                      immediately upon successful payment.
                    </small>
                  </div>
                )}
              </div>
            </div>

            <hr className="my-4" />

            <div className="d-flex align-items-center justify-content-between gap-3">
              <Link to="/login" className="btn btn-outline-secondary">
                <i className="bi bi-arrow-left me-2" />
                Back to Login
              </Link>
              <button
                type="submit"
                className="btn btn-primary px-5 py-2 fw-semibold"
                disabled={loading}
              >
                {loading ? (
                  <>
                    <span className="spinner-border spinner-border-sm me-2" />
                    Submitting…
                  </>
                ) : (
                  <>
                    <i className="bi bi-send me-2" />
                    Submit Request
                  </>
                )}
              </button>
            </div>
          </form>
        </div>
      </div>

      {/* Plan selection modal */}
      {showPlanModal && (
        <>
          <div className="modal-backdrop fade show" style={{ zIndex: 1050 }} onClick={() => setShowPlanModal(false)} />
          <div className="modal fade show d-block" style={{ zIndex: 1055 }} tabIndex="-1">
            <div className="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title">
                    <i className="bi bi-box-seam me-2" />
                    Choose Your Plan
                  </h5>
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setShowPlanModal(false)}
                  />
                </div>
                <div className="modal-body">
                  {tiersLoading ? (
                    <div className="text-center py-4">
                      <div className="spinner-border text-primary" />
                      <p className="mt-3 text-muted">Loading plans…</p>
                    </div>
                  ) : tiers.length === 0 ? (
                    <p className="text-center text-muted">No plans available.</p>
                  ) : (
                    <div className="row g-3">
                      {tiers.map((tier) => (
                        <div key={tier.id} className="col-md-4">
                          <div
                            className={`plan-card h-100 ${selectedPlan?.id === tier.id ? 'selected' : ''} ${tier.is_featured ? 'featured' : ''}`}
                            onClick={() => handleSelectPlan(tier)}
                          >
                            {tier.is_featured && (
                              <div className="text-center mb-2">
                                <span className="badge bg-primary">Most Popular</span>
                              </div>
                            )}
                            <h5 className="fw-bold mb-1">{tier.name}</h5>
                            <p className="text-muted mb-3" style={{ fontSize: '0.85rem' }}>
                              {tier.description}
                            </p>
                            <div className="plan-price mb-1">
                              <sup>$</sup>
                              {tier.price_monthly}
                              <sub>/mo</sub>
                            </div>
                            {tier.price_yearly && (
                              <p className="text-muted mb-3" style={{ fontSize: '0.8rem' }}>
                                ${tier.price_yearly}/year (save{' '}
                                {Math.round(100 - (tier.price_yearly / (tier.price_monthly * 12)) * 100)}%)
                              </p>
                            )}
                            <hr />
                            <div className="mb-3">
                              {(tier.features || []).map((f, i) => (
                                <div key={i} className="plan-feature">
                                  <i className="bi bi-check-circle-fill" />
                                  <span>{f}</span>
                                </div>
                              ))}
                              {tier.max_users && (
                                <div className="plan-feature">
                                  <i className="bi bi-people-fill text-primary" style={{ color: '#0d6efd' }} />
                                  <span>
                                    {tier.max_users === -1 ? 'Unlimited' : `Up to ${tier.max_users}`} users
                                  </span>
                                </div>
                              )}
                              {tier.max_shipments && (
                                <div className="plan-feature">
                                  <i className="bi bi-truck text-primary" style={{ color: '#0d6efd' }} />
                                  <span>
                                    {tier.max_shipments === -1 ? 'Unlimited' : `${tier.max_shipments}`} shipments/mo
                                  </span>
                                </div>
                              )}
                            </div>
                            <button
                              type="button"
                              className={`btn w-100 ${selectedPlan?.id === tier.id ? 'btn-primary' : 'btn-outline-primary'}`}
                            >
                              {selectedPlan?.id === tier.id ? (
                                <>
                                  <i className="bi bi-check-circle me-2" />
                                  Selected
                                </>
                              ) : (
                                'Select Plan'
                              )}
                            </button>
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              </div>
            </div>
          </div>
        </>
      )}
    </div>
  );
}
