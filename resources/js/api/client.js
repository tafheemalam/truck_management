import axios from 'axios';

// ============================================================
// AXIOS INSTANCE
// ============================================================
const client = axios.create({
  baseURL: '/api',
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
});

// Request interceptor — attach token
client.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem('tt_token');
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => Promise.reject(error)
);

// Response interceptor — handle 401 and extract error messages
client.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      const slug = localStorage.getItem('tt_company_slug');
      localStorage.removeItem('tt_token');
      localStorage.removeItem('tt_company_slug');
      window.location.href = slug ? `/${slug}/login` : '/login';
      return Promise.reject(new Error('Session expired. Please log in again.'));
    }

    // Extract a human-readable error message
    const data = error.response?.data;
    let message = 'An unexpected error occurred.';
    if (typeof data === 'string') {
      message = data;
    } else if (data?.message) {
      message = data.message;
    } else if (data?.error) {
      message = data.error;
    } else if (data?.errors) {
      // Laravel validation errors — flatten to first message
      const firstKey = Object.keys(data.errors)[0];
      message = Array.isArray(data.errors[firstKey])
        ? data.errors[firstKey][0]
        : data.errors[firstKey];
    }
    error.userMessage = message;
    return Promise.reject(error);
  }
);

// Convenience wrappers
export const api = {
  get:    (url, config)        => client.get(url, config),
  post:   (url, data, config)  => client.post(url, data, config),
  put:    (url, data, config)  => client.put(url, data, config),
  patch:  (url, data, config)  => client.patch(url, data, config),
  delete: (url, config)        => client.delete(url, config),
};

// ============================================================
// AUTH SERVICE
// API wraps in { data: { token, user } } → unwrap to { token, user }
// ============================================================
export const authService = {
  login:          (credentials) => client.post('/auth/login', credentials).then((r) => r.data),
  logout:         ()            => client.post('/auth/logout').then((r) => r.data),
  getUser:        ()            => client.get('/auth/user').then((r) => r.data.data),
  forgotPassword: (data)        => client.post('/auth/forgot-password', data).then((r) => r.data),
  resetPassword:  (data)        => client.post('/auth/reset-password', data).then((r) => r.data),

  // 2FA
  twoFactorSetup:    ()            => client.get('/auth/2fa/setup').then((r) => r.data.data),
  twoFactorEnable:   (data)        => client.post('/auth/2fa/enable', data).then((r) => r.data),
  twoFactorDisable:  (data)        => client.post('/auth/2fa/disable', data).then((r) => r.data),
  twoFactorVerify:   (data, token) => client.post('/auth/2fa/verify', data, {
    headers: { Authorization: `Bearer ${token}` },
  }).then((r) => r.data.data),
};

// ============================================================
// SHIPMENT SERVICE
// ============================================================
export const shipmentService = {
  list:         (params)        => client.get('/shipments', { params }).then((r) => r.data),
  create:       (data)          => client.post('/shipments', data).then((r) => r.data),
  get:          (id)            => client.get(`/shipments/${id}`).then((r) => r.data),
  update:       (id, data)      => client.put(`/shipments/${id}`, data).then((r) => r.data),
  delete:       (id)            => client.delete(`/shipments/${id}`).then((r) => r.data),
  updateStatus:       (id, data) => client.post(`/shipments/${id}/status`, data).then((r) => r.data),
  uploadAttachments:  (id, fd)   => client.post(`/shipments/${id}/attachments`, fd, { headers: { 'Content-Type': 'multipart/form-data' } }).then((r) => r.data),
  deleteAttachment:   (id, attId)=> client.delete(`/shipments/${id}/attachments/${attId}`).then((r) => r.data),
};

// ============================================================
// USER SERVICE
// ============================================================
export const userService = {
  list:   (params)   => client.get('/users', { params }).then((r) => r.data),
  create: (data)     => client.post('/users', data).then((r) => r.data),
  update: (id, data) => client.put(`/users/${id}`, data).then((r) => r.data),
  delete: (id)       => client.delete(`/users/${id}`).then((r) => r.data),
};

// ============================================================
// ROLE SERVICE
// ============================================================
export const roleService = {
  list:            (params)   => client.get('/roles', { params }).then((r) => r.data),
  create:          (data)     => client.post('/roles', data).then((r) => r.data),
  update:          (id, data) => client.put(`/roles/${id}`, data).then((r) => r.data),
  delete:          (id)       => client.delete(`/roles/${id}`).then((r) => r.data),
  getPermissions:  (id)       => client.get(`/roles/${id}/permissions`).then((r) => r.data.data),
  savePermissions: (id, data) => client.post(`/roles/${id}/permissions`, data).then((r) => r.data),
};

// ============================================================
// REPORT SERVICE
// ============================================================
export const reportService = {
  getReport: (type, params) => client.get(`/reports/${type}`, { params }).then((r) => r.data.data),
  export:    (type, params) =>
    client.get(`/export/${type}`, { params, responseType: 'blob' }).then((r) => r.data),
};

// ============================================================
// SUPER ADMIN SERVICE
// ============================================================
export const saService = {
  getDashboard:        ()            => client.get('/sa/dashboard').then((r) => r.data.data),
  getCompanies:        (params)      => client.get('/sa/companies', { params }).then((r) => r.data),
  updateCompany:       (id, data)    => client.put(`/sa/companies/${id}`, data).then((r) => r.data),
  getSignups:          (params)      => client.get('/sa/signups', { params }).then((r) => r.data),
  reviewSignup:        (id, data)    => client.put(`/sa/signups/${id}/review`, data).then((r) => r.data),
  updateCompanyStatus: (id, data)    => client.post(`/sa/companies/${id}/status`, data).then((r) => r.data),
  getPricingTiers:     ()            => client.get('/sa/pricing-tiers').then((r) => r.data),
  savePricingTier:     (id, data)    =>
    id
      ? client.put(`/sa/pricing-tiers/${id}`, data).then((r) => r.data)
      : client.post('/sa/pricing-tiers', data).then((r) => r.data),
  deletePricingTier:   (id)          => client.delete(`/sa/pricing-tiers/${id}`).then((r) => r.data),
  getDiscounts:        (params)      => client.get('/sa/discounts', { params }).then((r) => r.data),
  saveDiscount:        (id, data)    =>
    id
      ? client.put(`/sa/discounts/${id}`, data).then((r) => r.data)
      : client.post('/sa/discounts', data).then((r) => r.data),
  deleteDiscount:      (id)          => client.delete(`/sa/discounts/${id}`).then((r) => r.data),
  getUnseenCount:      ()            => client.get('/sa/signups/unseen-count').then((r) => r.data),
};

// ============================================================
// MESSAGE SERVICE
// ============================================================
export const messageService = {
  list:   (shipmentId) =>
    client.get('/messages', { params: shipmentId ? { shipment_id: shipmentId } : {} }).then((r) => r.data),
  send:   (formData)   =>
    client.post('/messages', formData, { headers: { 'Content-Type': 'multipart/form-data' } }).then((r) => r.data),
  delete: (id)         => client.delete(`/messages/${id}`).then((r) => r.data),
};

// ============================================================
// PUBLIC SERVICE (no auth required)
// ============================================================
export const publicService = {
  register:           (data)    => client.post('/register', data).then((r) => r.data),
  getPricingTiers:    ()        => client.get('/pricing-tiers-public').then((r) => r.data),
  createPaymentIntent:(data)    => client.post('/payment-intent', data).then((r) => r.data),
  checkEmail:         (email)   => client.post('/check-email', { email }).then((r) => r.data),
  getCompanyBySlug:   (slug)    => client.get(`/company-by-slug/${slug}`).then((r) => r.data.data),
};

export default client;
