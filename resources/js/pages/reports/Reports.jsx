import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { reportService } from '../../api/client';
import StatusBadge from '../../components/common/StatusBadge';
import LoadingSpinner from '../../components/common/LoadingSpinner';

const REPORT_TYPES = [
  { key: 'summary',    label: 'Summary',        icon: 'bi-file-text' },
  { key: 'by_driver',  label: 'By Driver',      icon: 'bi-person-badge' },
  { key: 'by_broker',  label: 'By Broker',      icon: 'bi-building' },
  { key: 'by_status',  label: 'By Status',      icon: 'bi-tags' },
  { key: 'by_truck',   label: 'By Truck',       icon: 'bi-truck' },
  { key: 'revenue',    label: 'Revenue',         icon: 'bi-currency-dollar' },
  { key: 'detention',  label: 'Detention',       icon: 'bi-clock-history' },
];

const STATUSES = [
  'Open','Dispatched','Shipper','On Route','Empty',
  'Invoice Sent','Invoice Paid','Invoice Issue','Receiver',
  'Cancel','Delivered','Trailer','TONU','Dispute',
  'Truck Breakdown','BOL Received',
];

function StatCard({ icon, value, label, color = 'primary' }) {
  return (
    <div className="col-sm-6 col-xl-3">
      <div className="stat-card">
        <div className={`stat-card-icon ${color}`}>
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

export default function Reports() {
  const [reportType, setReportType] = useState('summary');
  const [dateFrom,   setDateFrom]   = useState('');
  const [dateTo,     setDateTo]     = useState('');
  const [status,     setStatus]     = useState('');
  const [driver,     setDriver]     = useState('');
  const [broker,     setBroker]     = useState('');
  const [exporting,  setExporting]  = useState(false);

  const filters = { date_from: dateFrom, date_to: dateTo, status, driver, broker };

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: ['reports', reportType, filters],
    queryFn:  () => reportService.getReport(reportType, filters),
    keepPreviousData: true,
  });

  const summary = data?.summary || {};
  const rows    = data?.rows    || data?.data || [];

  const handleExport = async () => {
    setExporting(true);
    try {
      const blob  = await reportService.export(reportType, filters);
      const url   = window.URL.createObjectURL(new Blob([blob]));
      const link  = document.createElement('a');
      link.href   = url;
      link.setAttribute('download', `report-${reportType}-${Date.now()}.csv`);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);
      toast.success('Report exported');
    } catch {
      toast.error('Export failed');
    } finally {
      setExporting(false);
    }
  };

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-bar-chart-line me-2 text-primary" />
          Reports
        </h1>
        <button
          className="btn btn-outline-success"
          onClick={handleExport}
          disabled={exporting}
        >
          {exporting ? (
            <><span className="spinner-border spinner-border-sm me-1" />Exporting…</>
          ) : (
            <><i className="bi bi-download me-1" />Export CSV</>
          )}
        </button>
      </div>

      <div className="d-flex gap-4 align-items-start">
        {/* Sidebar */}
        <div className="report-sidebar">
          <div className="content-card">
            <div className="p-2">
              <nav className="nav flex-column gap-1">
                {REPORT_TYPES.map((rt) => (
                  <button
                    key={rt.key}
                    className={`nav-link ${reportType === rt.key ? 'active' : ''}`}
                    onClick={() => setReportType(rt.key)}
                  >
                    <i className={`bi ${rt.icon}`} />
                    {rt.label}
                  </button>
                ))}
              </nav>
            </div>
          </div>
        </div>

        {/* Main content */}
        <div className="flex-grow-1 min-width-0">
          {/* Filter bar */}
          <div className="filter-bar mb-3">
            <div className="row g-2 align-items-end">
              <div className="col-md-2">
                <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>From Date</label>
                <input
                  type="date"
                  className="form-control form-control-sm"
                  value={dateFrom}
                  onChange={(e) => setDateFrom(e.target.value)}
                />
              </div>
              <div className="col-md-2">
                <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>To Date</label>
                <input
                  type="date"
                  className="form-control form-control-sm"
                  value={dateTo}
                  onChange={(e) => setDateTo(e.target.value)}
                />
              </div>
              <div className="col-md-2">
                <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>Status</label>
                <select
                  className="form-select form-select-sm"
                  value={status}
                  onChange={(e) => setStatus(e.target.value)}
                >
                  <option value="">All</option>
                  {STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
                </select>
              </div>
              <div className="col-md-2">
                <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>Driver</label>
                <input
                  type="text"
                  className="form-control form-control-sm"
                  value={driver}
                  onChange={(e) => setDriver(e.target.value)}
                  placeholder="Driver name"
                />
              </div>
              <div className="col-md-2">
                <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>Broker</label>
                <input
                  type="text"
                  className="form-control form-control-sm"
                  value={broker}
                  onChange={(e) => setBroker(e.target.value)}
                  placeholder="Broker name"
                />
              </div>
              <div className="col-md-2">
                <button className="btn btn-primary btn-sm w-100" onClick={() => refetch()}>
                  <i className="bi bi-funnel me-1" />
                  Apply
                </button>
              </div>
            </div>
          </div>

          {/* Stat cards */}
          <div className="row g-3 mb-4">
            <StatCard
              icon="bi-truck"
              value={summary.total_shipments?.toLocaleString()}
              label="Total Shipments"
              color="primary"
            />
            <StatCard
              icon="bi-currency-dollar"
              value={summary.total_revenue != null ? `$${Number(summary.total_revenue).toLocaleString()}` : null}
              label="Total Revenue"
              color="success"
            />
            <StatCard
              icon="bi-signpost-2"
              value={summary.total_miles != null ? `${Number(summary.total_miles).toLocaleString()} mi` : null}
              label="Total Miles"
              color="info"
            />
            <StatCard
              icon="bi-clock"
              value={summary.total_detention != null ? `$${Number(summary.total_detention).toLocaleString()}` : null}
              label="Total Detention"
              color="warning"
            />
          </div>

          {/* Results table */}
          <div className="content-card">
            <div className="card-header-custom">
              <i className="bi bi-table me-2" />
              {REPORT_TYPES.find((r) => r.key === reportType)?.label || 'Report'} Results
              {rows.length > 0 && (
                <span className="badge bg-secondary ms-2" style={{ fontSize: '0.7rem' }}>
                  {rows.length} rows
                </span>
              )}
            </div>

            {isLoading ? (
              <LoadingSpinner />
            ) : isError ? (
              <div className="alert alert-danger m-3">Failed to load report data.</div>
            ) : (
              <div className="table-responsive">
                <ReportTable type={reportType} rows={rows} />
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}

function ReportTable({ type, rows }) {
  if (rows.length === 0) {
    return (
      <div className="text-center text-muted py-5">
        <i className="bi bi-inbox fs-3 d-block mb-2" />
        No data found for the selected filters
      </div>
    );
  }

  if (type === 'by_driver' || type === 'by_broker' || type === 'by_truck') {
    const nameKey = type === 'by_driver' ? 'driver_name' : type === 'by_broker' ? 'broker_name' : 'truck_no';
    const nameLabel = type === 'by_driver' ? 'Driver' : type === 'by_broker' ? 'Broker' : 'Truck #';
    return (
      <table className="table table-hover mb-0">
        <thead className="table-light">
          <tr>
            <th>{nameLabel}</th>
            <th>Shipments</th>
            <th>Revenue</th>
            <th>Miles</th>
            <th>Detention</th>
            <th>Rev/Mile</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((r, i) => (
            <tr key={i}>
              <td className="fw-semibold">{r[nameKey] || '—'}</td>
              <td>{r.count || r.shipment_count || 0}</td>
              <td>{r.total_pay != null ? `$${Number(r.total_pay).toFixed(2)}` : '—'}</td>
              <td>{r.total_miles != null ? `${r.total_miles} mi` : '—'}</td>
              <td>{r.detention != null ? `$${Number(r.detention).toFixed(2)}` : '—'}</td>
              <td>
                {r.total_pay && r.total_miles && Number(r.total_miles) > 0
                  ? `$${(Number(r.total_pay) / Number(r.total_miles)).toFixed(3)}`
                  : '—'}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    );
  }

  if (type === 'by_status') {
    return (
      <table className="table table-hover mb-0">
        <thead className="table-light">
          <tr>
            <th>Status</th>
            <th>Count</th>
            <th>Revenue</th>
            <th>% of Total</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((r, i) => {
            const total = rows.reduce((sum, x) => sum + (x.count || 0), 0);
            return (
              <tr key={i}>
                <td><StatusBadge status={r.status} /></td>
                <td>{r.count || 0}</td>
                <td>{r.total_pay != null ? `$${Number(r.total_pay).toFixed(2)}` : '—'}</td>
                <td>
                  {total > 0 ? `${((r.count / total) * 100).toFixed(1)}%` : '—'}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    );
  }

  if (type === 'revenue' || type === 'detention') {
    const valKey   = type === 'revenue' ? 'total_pay' : 'detention';
    const valLabel = type === 'revenue' ? 'Revenue'   : 'Detention';
    return (
      <table className="table table-hover mb-0">
        <thead className="table-light">
          <tr>
            <th>Period</th>
            <th>{valLabel}</th>
            <th>Shipments</th>
            <th>Avg Per Shipment</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((r, i) => (
            <tr key={i}>
              <td className="fw-semibold">{r.period || r.month || r.date || '—'}</td>
              <td>{r[valKey] != null ? `$${Number(r[valKey]).toFixed(2)}` : '—'}</td>
              <td>{r.count || 0}</td>
              <td>
                {r[valKey] && r.count
                  ? `$${(Number(r[valKey]) / r.count).toFixed(2)}`
                  : '—'}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    );
  }

  // Summary — generic table
  return (
    <table className="table table-hover mb-0" style={{ fontSize: '0.875rem' }}>
      <thead className="table-light">
        <tr>
          <th>Order #</th>
          <th>Driver</th>
          <th>Broker</th>
          <th>Pickup</th>
          <th>Delivery</th>
          <th>Miles</th>
          <th>Pay</th>
          <th>Detention</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        {rows.map((r, i) => (
          <tr key={r.id || i}>
            <td>{r.order_no || `#${r.id}`}</td>
            <td>{r.driver_name || '—'}</td>
            <td>{r.broker_name || '—'}</td>
            <td>{r.pickup_location || '—'}</td>
            <td>{r.delivery_location || '—'}</td>
            <td>{r.total_miles != null ? `${r.total_miles} mi` : '—'}</td>
            <td>{r.total_pay != null ? `$${Number(r.total_pay).toFixed(2)}` : '—'}</td>
            <td>{r.detention != null ? `$${Number(r.detention).toFixed(2)}` : '—'}</td>
            <td><StatusBadge status={r.status} /></td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
