import React from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  BarController,
  LineController,
  BarElement,
  LineElement,
  PointElement,
  ArcElement,
  Title,
  Tooltip,
  Legend,
} from 'chart.js';
import { Bar } from 'react-chartjs-2';
import { api } from '../api/client';
import LoadingSpinner from '../components/common/LoadingSpinner';
import StatusBadge from '../components/common/StatusBadge';

ChartJS.register(
  CategoryScale, LinearScale,
  BarController, LineController,
  BarElement, LineElement, PointElement,
  ArcElement, Title, Tooltip, Legend
);

function StatCard({ icon, value, label, colorClass = 'primary', prefix = '', suffix = '' }) {
  return (
    <div className="col-sm-6 col-xl-3">
      <div className="stat-card">
        <div className={`stat-card-icon ${colorClass}`}>
          <i className={`bi ${icon}`} />
        </div>
        <div>
          <div className="stat-card-value">
            {prefix}{typeof value === 'number' ? value.toLocaleString() : (value ?? '—')}{suffix}
          </div>
          <div className="stat-card-label">{label}</div>
        </div>
      </div>
    </div>
  );
}

export default function Dashboard() {
  const { data, isLoading, isError } = useQuery({
    queryKey: ['dashboard'],
    queryFn:  () => api.get('/dashboard').then((r) => r.data.data),
  });

  if (isLoading) return <LoadingSpinner fullPage />;

  if (isError) {
    return (
      <div className="alert alert-danger d-flex gap-2 align-items-center">
        <i className="bi bi-exclamation-triangle-fill" />
        Failed to load dashboard data. Please refresh.
      </div>
    );
  }

  const stats            = data?.stats   || {};
  const charts           = data?.charts  || {};
  const recent           = data?.recent_shipments  || [];
  const companyBreakdown = data?.company_breakdown || [];
  const months           = charts.months || [];

  // Bar chart: shipments per month
  const barData = {
    labels: months.map((m) => m.label),
    datasets: [
      {
        label:           'Tickets',
        data:            months.map((m) => m.shipments),
        backgroundColor: 'rgba(13, 110, 253, 0.7)',
        borderRadius:    6,
        yAxisID:         'y',
      },
      {
        label:           'Revenue ($)',
        data:            months.map((m) => m.revenue),
        type:            'line',
        borderColor:     '#198754',
        backgroundColor: 'rgba(25,135,84,0.15)',
        tension:         0.4,
        fill:            true,
        yAxisID:         'y1',
      },
    ],
  };

  const barOptions = {
    responsive: true,
    interaction: { mode: 'index', intersect: false },
    scales: {
      y:  { type: 'linear', position: 'left',  title: { display: true, text: 'Tickets' } },
      y1: { type: 'linear', position: 'right', title: { display: true, text: 'Revenue ($)' }, grid: { drawOnChartArea: false } },
    },
    plugins: {
      legend: { position: 'top' },
      title:  { display: true, text: 'Tickets & Revenue — Last 6 Months' },
    },
  };

  // Stacked bar: status by company
  const companyLabels = companyBreakdown.map((c) => c.company_name);
  const companyBarData = {
    labels: companyLabels,
    datasets: [
      {
        label:           'Pending',
        data:            companyBreakdown.map((c) => c.pending),
        backgroundColor: '#ffc107',
        borderRadius:    4,
      },
      {
        label:           'In Progress',
        data:            companyBreakdown.map((c) => c.in_progress),
        backgroundColor: '#0d6efd',
        borderRadius:    4,
      },
      {
        label:           'Completed',
        data:            companyBreakdown.map((c) => c.completed),
        backgroundColor: '#198754',
        borderRadius:    4,
      },
    ],
  };

  const companyBarOptions = {
    responsive: true,
    plugins: {
      legend: { position: 'top' },
      title:  { display: false },
    },
    scales: {
      x: { stacked: true },
      y: { stacked: true, ticks: { precision: 0 } },
    },
  };

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-speedometer2 me-2 text-primary" />
          Dashboard
        </h1>
        <Link to="/shipments/new" className="btn btn-primary">
          <i className="bi bi-plus-lg me-2" />
          New Ticket
        </Link>
      </div>

      {/* Stat cards */}
      <div className="row g-3 mb-4">
        <StatCard
          icon="bi-truck"
          value={stats.active_shipments}
          label="Active Tickets"
          colorClass="primary"
        />
        <StatCard
          icon="bi-check-circle"
          value={stats.completed_this_month}
          label="Completed This Month"
          colorClass="success"
        />
        <StatCard
          icon="bi-currency-dollar"
          value={stats.monthly_revenue != null ? Number(stats.monthly_revenue).toFixed(0) : null}
          label="Monthly Revenue"
          colorClass="teal"
          prefix="$"
        />
        <StatCard
          icon="bi-receipt"
          value={stats.pending_invoices}
          label="Pending Invoices"
          colorClass="warning"
        />
      </div>

      {/* Charts row */}
      <div className="row g-3 mb-4">
        <div className="col-lg-8">
          <div className="content-card">
            <div className="card-header-custom">
              <i className="bi bi-bar-chart-line" />
              Performance Overview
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
              Status by Company
            </div>
            <div className="p-3">
              {companyBreakdown.length === 0 ? (
                <p className="text-muted text-center py-4">
                  <i className="bi bi-inbox d-block fs-3 mb-2" />
                  No data yet
                </p>
              ) : (
                <Bar data={companyBarData} options={companyBarOptions} />
              )}
            </div>
          </div>
        </div>
      </div>

      {/* Quick actions + recent shipments */}
      <div className="row g-3">
        {/* Quick actions */}
        <div className="col-lg-3">
          <div className="content-card">
            <div className="card-header-custom">
              <i className="bi bi-lightning" />
              Quick Actions
            </div>
            <div className="p-3 d-flex flex-column gap-2">
              <Link to="/shipments/new" className="btn btn-outline-primary text-start d-flex align-items-center gap-2">
                <i className="bi bi-plus-circle" /> New Ticket
              </Link>
              <Link to="/shipments" className="btn btn-outline-secondary text-start d-flex align-items-center gap-2">
                <i className="bi bi-list-ul" /> All Tickets
              </Link>
              <Link to="/reports" className="btn btn-outline-secondary text-start d-flex align-items-center gap-2">
                <i className="bi bi-file-earmark-bar-graph" /> Run Report
              </Link>
              <Link to="/users/new" className="btn btn-outline-secondary text-start d-flex align-items-center gap-2">
                <i className="bi bi-person-plus" /> Add User
              </Link>
            </div>
          </div>
        </div>

        {/* Recent shipments */}
        <div className="col-lg-9">
          <div className="content-card">
            <div className="card-header-custom d-flex justify-content-between align-items-center">
              <span>
                <i className="bi bi-clock-history me-1" /> Recent Tickets
              </span>
              <Link to="/shipments" className="btn btn-sm btn-outline-primary">
                View All
              </Link>
            </div>
            <div className="table-responsive">
              <table className="table table-hover mb-0">
                <thead className="table-light">
                  <tr>
                    <th>Order #</th>
                    <th>Company</th>
                    <th>Driver</th>
                    <th>Pickup</th>
                    <th>Delivery</th>
                    <th>Status</th>
                    <th>Pay</th>
                  </tr>
                </thead>
                <tbody>
                  {recent.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="text-center text-muted py-4">
                        No recent tickets found
                      </td>
                    </tr>
                  ) : (
                    recent.map((s) => (
                      <tr key={s.id}>
                        <td>
                          <Link to={`/shipments/${s.id}`} className="fw-semibold text-decoration-none">
                            #{s.order_no || s.id}
                          </Link>
                        </td>
                        <td>{s.company_name || '—'}</td>
                        <td>{s.driver_name || '—'}</td>
                        <td>{s.pickup_location || '—'}</td>
                        <td>{s.delivery_location || '—'}</td>
                        <td><StatusBadge status={s.status} /></td>
                        <td>{s.total_pay != null ? `$${Number(s.total_pay).toFixed(2)}` : '—'}</td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
