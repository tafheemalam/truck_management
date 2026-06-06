/* ============================================================
   TruckTracker – App JS
   ============================================================ */
(function ($) {
  'use strict';

  // ── Auto-initialize DataTables ──────────────────────────────
  // Pages can override by calling DataTable() themselves before DOMContentLoaded
  $(function () {
    if ($.fn.DataTable) {
      $('table[id$="Table"]:not(.no-dt)').each(function () {
        if (!$.fn.DataTable.isDataTable(this)) {
          $(this).DataTable({
            pageLength: 25,
            responsive: true,
            order: [],
            language: {
              search: '<i class="bi bi-search me-1"></i>',
              searchPlaceholder: 'Search...',
              lengthMenu: 'Show _MENU_',
              info: 'Showing _START_–_END_ of _TOTAL_',
              paginate: { previous: '‹', next: '›' }
            }
          });
        }
      });
    }

    // ── Confirm all data-confirm elements ──────────────────────
    $(document).on('click', '[data-confirm]', function (e) {
      const msg = $(this).data('confirm') || 'Are you sure?';
      if (!confirm(msg)) e.preventDefault();
    });

    // ── Flash auto-dismiss after 5 s ────────────────────────────
    setTimeout(function () {
      $('.alert.fade.show').alert('close');
    }, 5000);

    // ── Active sidebar link highlight ───────────────────────────
    const current = window.location.pathname.split('/').pop();
    $('.sidebar-nav .nav-link').each(function () {
      const href = $(this).attr('href') || '';
      if (href && href.split('/').pop() === current) {
        $(this).addClass('active');
      }
    });

    // ── Uppercase input for codes ───────────────────────────────
    $('input.text-uppercase, input[name="code"]').on('input', function () {
      const p = this.selectionStart;
      this.value = this.value.toUpperCase();
      this.setSelectionRange(p, p);
    });

    // ── Shipment status quick-change (select in list) ───────────
    $(document).on('change', '.status-select', function () {
      const $sel      = $(this);
      const id        = $sel.data('id');
      const newStatus = $sel.val();
      const csrf      = $('meta[name="csrf"]').attr('content') || '';

      $.post($sel.data('url') || 'shipment_ajax.php', {
        action: 'status',
        id: id,
        status: newStatus,
        csrf_token: csrf
      }).done(function (res) {
        if (res.ok) {
          Swal.fire({ icon: 'success', title: 'Status updated', timer: 1200, showConfirmButton: false });
        } else {
          Swal.fire('Error', res.error || 'Update failed', 'error');
          location.reload();
        }
      }).fail(function () {
        Swal.fire('Error', 'Request failed', 'error');
        location.reload();
      });
    });
  });

})(jQuery);
