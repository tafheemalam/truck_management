import React from 'react';

export default function Pagination({ currentPage, totalPages, onChange }) {
  if (!totalPages || totalPages <= 1) return null;

  const pages = [];
  const delta = 2;
  const start = Math.max(1, currentPage - delta);
  const end   = Math.min(totalPages, currentPage + delta);

  for (let i = start; i <= end; i++) {
    pages.push(i);
  }

  return (
    <nav aria-label="Table pagination">
      <ul className="pagination pagination-sm mb-0 justify-content-end">
        {/* First */}
        <li className={`page-item ${currentPage === 1 ? 'disabled' : ''}`}>
          <button className="page-link" onClick={() => onChange(1)} disabled={currentPage === 1}>
            <i className="bi bi-chevron-double-left" />
          </button>
        </li>

        {/* Prev */}
        <li className={`page-item ${currentPage === 1 ? 'disabled' : ''}`}>
          <button
            className="page-link"
            onClick={() => onChange(currentPage - 1)}
            disabled={currentPage === 1}
          >
            <i className="bi bi-chevron-left" />
          </button>
        </li>

        {/* Left ellipsis */}
        {start > 1 && (
          <li className="page-item disabled">
            <span className="page-link">…</span>
          </li>
        )}

        {/* Page numbers */}
        {pages.map((page) => (
          <li key={page} className={`page-item ${page === currentPage ? 'active' : ''}`}>
            <button className="page-link" onClick={() => onChange(page)}>
              {page}
            </button>
          </li>
        ))}

        {/* Right ellipsis */}
        {end < totalPages && (
          <li className="page-item disabled">
            <span className="page-link">…</span>
          </li>
        )}

        {/* Next */}
        <li className={`page-item ${currentPage === totalPages ? 'disabled' : ''}`}>
          <button
            className="page-link"
            onClick={() => onChange(currentPage + 1)}
            disabled={currentPage === totalPages}
          >
            <i className="bi bi-chevron-right" />
          </button>
        </li>

        {/* Last */}
        <li className={`page-item ${currentPage === totalPages ? 'disabled' : ''}`}>
          <button
            className="page-link"
            onClick={() => onChange(totalPages)}
            disabled={currentPage === totalPages}
          >
            <i className="bi bi-chevron-double-right" />
          </button>
        </li>
      </ul>
    </nav>
  );
}
