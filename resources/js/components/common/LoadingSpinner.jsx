import React from 'react';

export default function LoadingSpinner({ fullPage = false, size = 'md', text = 'Loading…' }) {
  const sizeClass = size === 'sm' ? 'spinner-border-sm' : '';

  if (fullPage) {
    return (
      <div
        className="d-flex flex-column align-items-center justify-content-center"
        style={{ minHeight: '60vh' }}
      >
        <div className={`spinner-border text-primary ${sizeClass}`} role="status">
          <span className="visually-hidden">{text}</span>
        </div>
        {text && <p className="mt-3 text-muted">{text}</p>}
      </div>
    );
  }

  return (
    <div className="d-flex align-items-center justify-content-center py-5">
      <div className={`spinner-border text-primary ${sizeClass}`} role="status">
        <span className="visually-hidden">{text}</span>
      </div>
    </div>
  );
}
