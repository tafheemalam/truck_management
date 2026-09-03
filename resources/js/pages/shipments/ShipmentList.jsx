import React, { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { shipmentService, api } from '../../api/client';
import { formatDateTime } from '../../utils/format';
import { useAuth } from '../../contexts/AuthContext';
import StatusBadge from '../../components/common/StatusBadge';
import LoadingSpinner from '../../components/common/LoadingSpinner';
import Pagination from '../../components/common/Pagination';
import ConfirmModal from '../../components/common/ConfirmModal';

const STATUSES = [
  'Open','Dispatched','Shipper','On Route','Empty',
  'Invoice Sent','Invoice Paid','Invoice Issue','Receiver',
  'Cancel','Delivered','Trailer','TONU','Dispute',
  'Truck Breakdown','BOL Received',
];

const PER_PAGE = 25;

const fmtDate = (d) => formatDateTime(d) ?? '—';

export default function ShipmentList() {
  const queryClient    = useQueryClient();
  const navigate       = useNavigate();
  const { hasPermission } = useAuth();
  const canAdd    = hasPermission('shipments', 'can_add');
  const canEdit   = hasPermission('shipments', 'can_edit');
  const canDelete = hasPermission('shipments', 'can_delete');
  const canExport = hasPermission('shipments', 'can_export');

  const [page,             setPage]             = useState(1);
  const [search,           setSearch]           = useState('');
  const [status,           setStatus]           = useState('');
  const [driver,           setDriver]           = useState('');
  const [company,          setCompany]          = useState('');
  const [dateFrom,         setDateFrom]         = useState('');
  const [dateTo,           setDateTo]           = useState('');
  const [deleteId,         setDeleteId]         = useState(null);
  const [exporting,        setExporting]        = useState(false);
  const [updatingStatusId, setUpdatingStatusId] = useState(null);

  const queryParams = { page, per_page: PER_PAGE, search, status, driver, company, date_from: dateFrom, date_to: dateTo };

  const { data, isLoading, isError } = useQuery({
    queryKey: ['shipments', queryParams],
    queryFn:  () => shipmentService.list(queryParams),
    keepPreviousData: true,
  });

  const statusMutation = useMutation({
    mutationFn: ({ id, newStatus }) => shipmentService.updateStatus(id, { status: newStatus }),
    onSuccess: (_, vars) => {
      toast.success(`Status → ${vars.newStatus}`);
      queryClient.invalidateQueries({ queryKey: ['shipments'] });
      setUpdatingStatusId(null);
    },
    onError: (err) => {
      toast.error(err.userMessage || 'Failed to update status');
      setUpdatingStatusId(null);
    },
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => shipmentService.delete(id),
    onSuccess: () => {
      toast.success('Ticket deleted successfully');
      queryClient.invalidateQueries({ queryKey: ['shipments'] });
      setDeleteId(null);
    },
    onError: (err) => {
      toast.error(err.userMessage || 'Failed to delete issue');
      setDeleteId(null);
    },
  });

  const shipments   = data?.data || data?.shipments || [];
  const totalPages  = data?.last_page || data?.total_pages || 1;
  const total       = data?.total || shipments.length;

  const handleSearch = (e) => {
    e.preventDefault();
    setPage(1);
  };

  const handleReset = () => {
    setSearch(''); setStatus(''); setDriver(''); setCompany('');
    setDateFrom(''); setDateTo(''); setPage(1);
  };

  const handleExport = async () => {
    setExporting(true);
    try {
      const blob = await api.get('/export/shipments', {
        params: { search, status, driver, company, date_from: dateFrom, date_to: dateTo },
        responseType: 'blob',
      });
      const url  = window.URL.createObjectURL(new Blob([blob.data]));
      const link = document.createElement('a');
      link.href  = url;
      link.setAttribute('download', `shipments-${Date.now()}.csv`);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);
      toast.success('Export downloaded');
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
          <i className="bi bi-truck me-2 text-primary" />
          Tickets
          {total > 0 && <span className="badge bg-secondary ms-2" style={{ fontSize: '0.7rem' }}>{total}</span>}
        </h1>
        <div className="d-flex gap-2">
          {canExport && (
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
          )}
          {canAdd && (
            <Link to="/shipments/new" className="btn btn-primary">
              <i className="bi bi-plus-lg me-2" />
              New Ticket
            </Link>
          )}
        </div>
      </div>

      {/* Filter bar */}
      <div className="filter-bar">
        <form onSubmit={handleSearch}>
          <div className="row g-2 align-items-end">
            <div className="col-md-3">
              <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>Search</label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Order #, driver, broker, load #…"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>
            <div className="col-md-2">
              <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>Status</label>
              <select
                className="form-select form-select-sm"
                value={status}
                onChange={(e) => { setStatus(e.target.value); setPage(1); }}
              >
                <option value="">All Statuses</option>
                {STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
              </select>
            </div>
            <div className="col-md-2">
              <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>Driver</label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Driver name"
                value={driver}
                onChange={(e) => setDriver(e.target.value)}
              />
            </div>
            <div className="col-md-2">
              <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>Company</label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder="Company name"
                value={company}
                onChange={(e) => setCompany(e.target.value)}
              />
            </div>
            <div className="col-md-1">
              <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>From</label>
              <input
                type="date"
                className="form-control form-control-sm"
                value={dateFrom}
                onChange={(e) => setDateFrom(e.target.value)}
              />
            </div>
            <div className="col-md-1">
              <label className="form-label mb-1" style={{ fontSize: '0.8rem', fontWeight: 600 }}>To</label>
              <input
                type="date"
                className="form-control form-control-sm"
                value={dateTo}
                onChange={(e) => setDateTo(e.target.value)}
              />
            </div>
            <div className="col-md-1 d-flex gap-1">
              <button type="submit" className="btn btn-primary btn-sm">
                <i className="bi bi-search" />
              </button>
              <button type="button" className="btn btn-outline-secondary btn-sm" onClick={handleReset}>
                <i className="bi bi-x-lg" />
              </button>
            </div>
          </div>
        </form>
      </div>

      {/* Table */}
      <div className="content-card">
        {isLoading ? (
          <LoadingSpinner />
        ) : isError ? (
          <div className="alert alert-danger m-3">Failed to load issues.</div>
        ) : (
          <>
            <div className="table-responsive">
              <table className="table table-hover mb-0" style={{ fontSize: '0.85rem' }}>
                <thead className="table-light">
                  <tr>
                    <th>ID</th>
                    <th>Order #</th>
                    <th>Driver</th>
                    <th>Broker</th>
                    <th>Load #</th>
                    <th>Truck #</th>
                    <th>Weight</th>
                    <th>Pickup Date</th>
                    <th>Delivery Date</th>
                    <th>Accessorial</th>
                    <th>Total Pay</th>
                    <th>Miles</th>
                    <th>Summary</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {shipments.length === 0 ? (
                    <tr>
                      <td colSpan={15} className="text-center text-muted py-5">
                        <i className="bi bi-inbox fs-3 d-block mb-2" />
                        No issues found
                      </td>
                    </tr>
                  ) : (
                    shipments.map((s) => (
                      <tr key={s.id}>
                        <td className="text-muted">{s.id}</td>
                        <td>
                          <div className="d-flex align-items-center gap-1">
                            <Link to={`/shipments/${s.id}`} className="fw-semibold text-decoration-none">
                              {s.order_no || `#${s.id}`}
                            </Link>
                            {s.attachments_count > 0 && (
                              <span
                                className="badge rounded-pill bg-info text-dark"
                                style={{ fontSize: '0.65rem', padding: '2px 5px' }}
                                title={`${s.attachments_count} attachment${s.attachments_count > 1 ? 's' : ''}`}
                              >
                                <i className="bi bi-paperclip me-1" />
                                {s.attachments_count}
                              </span>
                            )}
                          </div>
                        </td>
                        <td>{s.driver_name || '—'}</td>
                        <td>{s.broker_name || '—'}</td>
                        <td>{s.load_no || '—'}</td>
                        <td>{s.truck_no || '—'}</td>
                        <td>{s.weight ? `${s.weight} lbs` : '—'}</td>
                        <td>{fmtDate(s.pickup_date)}</td>
                        <td>{fmtDate(s.delivery_date)}</td>
                        <td>{s.detention != null ? `$${Number(s.detention).toFixed(2)}` : '—'}</td>
                        <td>{s.total_pay != null ? `$${Number(s.total_pay).toFixed(2)}` : '—'}</td>
                        <td>{s.total_miles != null ? `${s.total_miles} mi` : '—'}</td>
                        <td style={{ maxWidth: 150, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                          {s.summary || '—'}
                        </td>
                        <td>
                          {updatingStatusId === s.id ? (
                            <span className="spinner-border spinner-border-sm text-primary" />
                          ) : canEdit ? (
                            <select
                              className="form-select form-select-sm"
                              value={s.status}
                              style={{ fontSize: '0.75rem', minWidth: 130 }}
                              onChange={(e) => {
                                setUpdatingStatusId(s.id);
                                statusMutation.mutate({ id: s.id, newStatus: e.target.value });
                              }}
                            >
                              {STATUSES.map((st) => (
                                <option key={st} value={st}>{st}</option>
                              ))}
                            </select>
                          ) : (
                            <span className={`badge text-bg-${
                              s.status === 'Delivered' ? 'success' :
                              s.status === 'Cancel'    ? 'danger'  :
                              s.status === 'Open'      ? 'secondary' : 'primary'
                            }`}>{s.status}</span>
                          )}
                        </td>
                        <td>
                          <div className="d-flex gap-1">
                            <Link
                              to={`/shipments/${s.id}`}
                              className="btn btn-xs btn-outline-primary"
                              style={{ padding: '2px 8px', fontSize: '0.75rem' }}
                              title="View"
                            >
                              <i className="bi bi-eye" />
                            </Link>
                            {canEdit && (
                              <Link
                                to={`/shipments/${s.id}/edit`}
                                className="btn btn-xs btn-outline-secondary"
                                style={{ padding: '2px 8px', fontSize: '0.75rem' }}
                                title="Edit"
                              >
                                <i className="bi bi-pencil" />
                              </Link>
                            )}
                            {canDelete && (
                              <button
                                className="btn btn-xs btn-outline-danger"
                                style={{ padding: '2px 8px', fontSize: '0.75rem' }}
                                title="Delete"
                                onClick={() => setDeleteId(s.id)}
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

            {/* Pagination */}
            <div className="p-3 border-top d-flex align-items-center justify-content-between">
              <small className="text-muted">
                Showing {shipments.length} of {total} records
              </small>
              <Pagination
                currentPage={page}
                totalPages={totalPages}
                onChange={setPage}
              />
            </div>
          </>
        )}
      </div>

      {/* Delete confirm */}
      <ConfirmModal
        show={Boolean(deleteId)}
        title="Delete Ticket"
        message="Are you sure you want to delete this issue? This action cannot be undone."
        onConfirm={() => deleteMutation.mutate(deleteId)}
        onCancel={() => setDeleteId(null)}
        loading={deleteMutation.isPending}
        variant="danger"
        confirmLabel="Delete"
      />
    </div>
  );
}
