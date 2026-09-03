import React from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  BarElement,
  ArcElement,
  Title,
  Tooltip,
  Legend,
} from 'chart.js';
import { Bar, Doughnut } from 'react-chartjs-2';
import { saService } from '../../api/client';
import LoadingSpinner from '../../components/common/LoadingSpinner';
import StatusBadge from '../../components/common/StatusBadge';

ChartJS.register(CategoryScale, LinearScale, BarElement, ArcElement, Title, Tooltip, Legend);

function StatCard({ icon, value, label, colorClass = 'primary' }) {
  return (
    <div className="col-sm-6 col-xl-3">
      <div className="stat-card">
        <div className={`stat-card-icon ${colorClass}`}>
          <i className={`bi ${icon}`} />
        </div>
        <div>
          <div className="stat-card-value">{value ?? '—'}</div>
          <div className="stat-card-label">{label}</div>
        </div>
      </div>
    </div>
  );
}

export default function SaDashboard() {
  const { data, isLoading, isError } = useQuery({
    queryKey: ['sa-dashboard'],
    queryFn:  saService.getDashboard,
    refetchInterval: 120_000,
  });

  if (isLoading) return <LoadingSpinner fullPage />;

  if (isError) {
    return (
      <div className="alert alert-danger d-flex gap-2">
        <i className="bi bi-exclamation-triangle-fill" />
        Failed to load SA dashboard. Please refresh.
      </div>
    );
  }

  const stats          = data?.stats    || {};
  const charts         = data?.charts   || {};
  const recent         = data?.recent_requests  || [];
  const expiring       = data?.expiring_trials  || [];
  const companyTickets = data?.company_tickets  || [];

  const months = charts.months || [];

  // Bar chart: requests trend
  const barData = {
    labels: months.map((m) => m.label),
    datasets: [
      {
        label:           'Total Requests',
        data:            months.map((m) => m.total),
        backgroundColor: 'rgba(13,110,253,0.7)',
        borderRadius:    6,
      },
      {
        label:           'Approved',
        data:            months.map((m) => m.approved),
        backgroundColor: 'rgba(25,135,84,0.7)',
        borderRadius:    6,
      },
    ],
  };

  const barOptions = {
    responsive: true,
    plugins: {
      legend: { position: 'top' },
      title:  { display: true, text: 'Subscription Requests — Last 6 Months' },
    },
  };

  // Doughnut: pending/approved/rejected
  const doughnutData = {
    labels: ['Pending', 'Approved', 'Rejected'],
    datasets: [{
      data: [
        stats.pending_requests  || 0,
        stats.approved          || 0,
        stats.rejected          || 0,
      ],
      backgroundColor: ['#ffc107', '#198754', '#dc3545'],
      borderWidth: 2,
    }],
  };

  const doughnutOptions = {
    responsive: true,
    plugins: {
      legend: { position: 'right' },
      title:  { display: true, text: 'Request Breakdown' },
    },
  };

  const pending = stats.pending_requests || 0;

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-speedometer2 me-2 text-primary" />
          Super Admin Dashboard
        </h1>
        <Link to="/sa/signups" className="btn btn-primary">
          <i className="bi bi-person-check me-2" />
          Review Requests
        </Link>
      </div>

      {/* Alert banner */}
      {pending > 0 && (
        <div className="alert alert-warning d-flex align-items-center gap-3 mb-4">
          <i className="bi bi-exclamation-triangle-fill fs-4" />
          <div>
            <strong>{pending} pending subscription request{pending > 1 ? 's' : ''}</strong> awaiting your review.
          </div>
          <Link to="/sa/signups" className="btn btn-warning btn-sm ms-auto">
            Review Now <i className="bi bi-arrow-right ms-1" />
          </Link>
        </div>
      )}

      {/* Stat cards — 8 cards */}
      <div className="row g-3 mb-4">
        <StatCard icon="bi-hourglass-split"   value={stats.pending_requests}   label="Pending Requests"    colorClass="warning" />
        <StatCard icon="bi-check-circle"       value={stats.approved}           label="Approved"            colorClass="success" />
        <StatCard icon="bi-x-circle"           value={stats.rejected}           label="Rejected"            colorClass="danger" />
        <StatCard icon="bi-currency-dollar"    value={stats.expected_mrr != null ? `$${Number(stats.expected_mrr).toFixed(0)}` : null} label="Expected MRR" colorClass="teal" />
        <StatCard icon="bi-building-check"     value={stats.active_companies}   label="Active Companies"    colorClass="primary" />
        <StatCard icon="bi-gift"               value={stats.on_trial}           label="On Trial"            colorClass="info" />
        <StatCard icon="bi-building-slash"     value={stats.suspended}          label="Suspended"           colorClass="danger" />
        <StatCard icon="bi-people"             value={stats.total_requests}     label="Total Requests"      colorClass="secondary" />
      </div>

      {/* Charts */}
      <div className="row g-3 mb-4">
        <div className="col-lg-8">
          <div className="content-card">
            <div className="card-header-custom">
              <i className="bi bi-bar-chart-line" />
              Request Trend
            </div>
            <div className="p-3">
              <Bar data={barData} options={barOptions} height={100} />
            </div>
          </div>
        </div>
        <div className="col-lg-4">
          <div className="content-card h-100">
            <div className="card-header-custom">
              <i className="bi bi-building" />
              Ticket Status by Company
            </div>
            <div className="table-responsive">
              <table className="table table-hover mb-0" style={{ fontSize: '0.82rem' }}>
                <thead className="table-light">
                  <tr>
                    <th>Company</th>
                    <th className="text-center text-warning">Pending</th>
                    <th className="text-center text-primary">In Progress</th>
                    <th className="text-center text-success">Completed</th>
                  </tr>
                </thead>
                <tbody>
                  {companyTickets.length === 0 ? (
                    <tr>
                      <td colSpan={4} className="text-center text-muted py-3">No data</td>
                    </tr>
                  ) : (
                    companyTickets.map((c, i) => (
                      <tr key={i}>
                        <td className="fw-semibold">{c.company_name}</td>
                        <td className="text-center">
                          {c.pending > 0 ? <span className="badge text-bg-warning">{c.pending}</span> : <span className="text-muted">—</span>}
                        </td>
                        <td className="text-center">
                          {c.in_progress > 0 ? <span className="badge text-bg-primary">{c.in_progress}</span> : <span className="text-muted">—</span>}
                        </td>
                        <td className="text-center">
                          {c.completed > 0 ? <span className="badge text-bg-success">{c.completed}</span> : <span className="text-muted">—</span>}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <div className="row g-3">
        {/* Recent requests */}
        <div className="col-lg-8">
          <div className="content-card">
            <div className="card-header-custom d-flex justify-content-between">
              <span>
                <i className="bi bi-clock-history me-1" />
                Recent Requests
              </span>
              <Link to="/sa/signups" className="btn btn-sm btn-outline-primary">View All</Link>
            </div>
            <div className="table-responsive">
              <table className="table table-hover mb-0" style={{ fontSize: '0.85rem' }}>
                <thead className="table-light">
                  <tr>
                    <th>Company</th>
                    <th>Contact</th>
                    <th>Plan</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Submitted</th>
                  </tr>
                </thead>
                <tbody>
                  {recent.length === 0 ? (
                    <tr>
                      <td colSpan={6} className="text-center text-muted py-4">
                        No recent requests
                      </td>
                    </tr>
                  ) : (
                    recent.map((r) => (
                      <tr key={r.id} className={r.status === 'pending' ? 'table-warning' : ''}>
                        <td className="fw-semibold">{r.company_name}</td>
                        <td>{r.contact_name}</td>
                        <td>{r.plan_name || '—'}</td>
                        <td>
                          <span className={`badge text-bg-${r.payment_option === 'paid' ? 'success' : 'info'}`}>
                            {r.payment_option === 'paid' ? 'Paid' : 'Trial'}
                          </span>
                        </td>
                        <td>
                          <span className={`badge text-bg-${
                            r.status === 'pending'  ? 'warning' :
                            r.status === 'approved' ? 'success' : 'danger'
                          }`}>
                            {r.status}
                          </span>
                        </td>
                        <td className="text-muted">
                          {r.created_at ? new Date(r.created_at).toLocaleDateString() : '—'}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>

        {/* Expiring trials */}
        <div className="col-lg-4">
          <div className="content-card">
            <div className="card-header-custom">
              <i className="bi bi-calendar-x text-warning me-1" />
              Expiring Trials
            </div>
            <div className="p-3">
              {expiring.length === 0 ? (
                <p className="text-muted text-center py-3">
                  <i className="bi bi-check-circle-fill text-success d-block fs-4 mb-2" />
                  No trials expiring soon
                </p>
              ) : (
                <div className="d-flex flex-column gap-2">
                  {expiring.map((c) => (
                    <div
                      key={c.id}
                      className="d-flex align-items-center justify-content-between p-2 rounded-2 border"
                    >
                      <div>
                        <div className="fw-semibold" style={{ fontSize: '0.875rem' }}>
                          {c.company_name}
                        </div>
                        <small className="text-muted">{c.email}</small>
                      </div>
                      <span className={`badge text-bg-${c.days_left <= 3 ? 'danger' : 'warning'}`}>
                        {c.days_left}d left
                      </span>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
