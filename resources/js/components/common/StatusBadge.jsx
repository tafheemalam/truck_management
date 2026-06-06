import React from 'react';

const STATUS_COLORS = {
  open:            'secondary',
  dispatched:      'primary',
  shipper:         'info',
  'on route':      'primary',
  empty:           'warning',
  'invoice sent':  'warning',
  'invoice paid':  'success',
  'invoice issue': 'danger',
  receiver:        'info',
  cancel:          'danger',
  delivered:       'success',
  trailer:         'secondary',
  tonu:            'danger',
  dispute:         'danger',
  'truck breakdown': 'danger',
  'bol received':  'success',
};

export default function StatusBadge({ status }) {
  if (!status) return null;
  const key   = status.toLowerCase();
  const color = STATUS_COLORS[key] || 'secondary';
  return (
    <span className={`badge text-bg-${color} badge-status`}>
      {status}
    </span>
  );
}
