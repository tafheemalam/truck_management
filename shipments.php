<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
blockSuperAdmin();
guard('shipments', 'can_view');

$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();

// Filters
$fStatus  = trim($_GET['status']  ?? '');
$fDriver  = trim($_GET['driver']  ?? '');
$fBroker  = trim($_GET['broker']  ?? '');
$fTruck   = trim($_GET['truck']   ?? '');
$fFrom    = trim($_GET['from']    ?? '');
$fTo      = trim($_GET['to']      ?? '');
$fSearch  = trim($_GET['search']  ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 25;

// Build WHERE
$params = [];
$wheres = [];

if (!$isSA) {
    $wheres[] = 's.company_id = ?';
    $params[] = $companyId;
}
if ($fStatus)  { $wheres[] = 's.status = ?';               $params[] = $fStatus; }
if ($fDriver)  { $wheres[] = 's.driver_name LIKE ?';       $params[] = "%$fDriver%"; }
if ($fBroker)  { $wheres[] = 's.broker_name LIKE ?';       $params[] = "%$fBroker%"; }
if ($fTruck)   { $wheres[] = 's.truck_no LIKE ?';          $params[] = "%$fTruck%"; }
if ($fFrom)    { $wheres[] = 's.pickup_date >= ?';         $params[] = $fFrom; }
if ($fTo)      { $wheres[] = 's.pickup_date <= ?';         $params[] = $fTo; }
if ($fSearch)  {
    $wheres[] = '(s.order_no LIKE ? OR s.load_no LIKE ? OR s.summary LIKE ? OR s.driver_name LIKE ?)';
    $params   = array_merge($params, ["%$fSearch%","%$fSearch%","%$fSearch%","%$fSearch%"]);
}

$whereSQL = $wheres ? 'WHERE ' . implode(' AND ', $wheres) : '';

// Count
$countStmt = $db->prepare("SELECT COUNT(*) FROM shipments s $whereSQL");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$pag    = paginate($total, $page, $perPage);
$params[] = $pag['perPage'];
$params[] = $pag['offset'];

$companyJoin = $isSA ? 'LEFT JOIN companies c ON s.company_id = c.id' : '';
$companyCol  = $isSA ? 'c.name AS company_name,' : '';

$stmt = $db->prepare("
    SELECT s.*, $companyCol
           u.first_name, u.last_name
    FROM shipments s
    $companyJoin
    LEFT JOIN users u ON s.created_by = u.id
    $whereSQL
    ORDER BY s.id DESC
    LIMIT ? OFFSET ?
");
$stmt->execute($params);
$shipments = $stmt->fetchAll();

$pageTitle = 'Shipments';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0"><i class="bi bi-truck me-2 text-primary"></i>Shipments</h4>
  <div class="d-flex gap-2">
    <?php if (hasPermission('shipments','can_export')): ?>
    <a href="<?= BASE_PATH ?>/export.php?type=shipments&<?= http_build_query(array_filter(['status'=>$fStatus,'driver'=>$fDriver,'broker'=>$fBroker,'truck'=>$fTruck,'from'=>$fFrom,'to'=>$fTo,'search'=>$fSearch])) ?>"
       class="btn btn-sm btn-outline-success">
      <i class="bi bi-file-earmark-excel me-1"></i>Export CSV
    </a>
    <?php endif; ?>
    <?php if (hasPermission('shipments','can_add')): ?>
    <a href="<?= BASE_PATH ?>/shipment_form.php" class="btn btn-sm btn-primary">
      <i class="bi bi-plus-lg me-1"></i>New Shipment
    </a>
    <?php endif; ?>
  </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-3">
        <input type="text" name="search" class="form-control form-control-sm"
               placeholder="Search order/load/summary..." value="<?= e($fSearch) ?>">
      </div>
      <div class="col-6 col-md-2">
        <select name="status" class="form-select form-select-sm">
          <option value="">All Statuses</option>
          <?php foreach (getStatuses() as $st): ?>
            <option value="<?= e($st) ?>" <?= $fStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <input type="text" name="driver" class="form-control form-control-sm"
               placeholder="Driver..." value="<?= e($fDriver) ?>">
      </div>
      <div class="col-6 col-md-2">
        <input type="date" name="from" class="form-control form-control-sm"
               title="Pickup from" value="<?= e($fFrom) ?>">
      </div>
      <div class="col-6 col-md-2">
        <input type="date" name="to" class="form-control form-control-sm"
               title="Pickup to" value="<?= e($fTo) ?>">
      </div>
      <div class="col-12 col-md-1 d-flex gap-1">
        <button type="submit" class="btn btn-sm btn-primary flex-fill">
          <i class="bi bi-search"></i>
        </button>
        <a href="<?= BASE_PATH ?>/shipments.php" class="btn btn-sm btn-outline-secondary flex-fill">
          <i class="bi bi-x"></i>
        </a>
      </div>
    </form>
  </div>
</div>

<!-- Table -->
<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small" id="shipmentsTable">
        <thead class="table-dark">
          <tr>
            <th>ID</th>
            <th>Order #</th>
            <?php if ($isSA): ?><th>Company</th><?php endif; ?>
            <th>Driver</th>
            <th>Broker</th>
            <th>Load #</th>
            <th>Truck #</th>
            <th>Weight</th>
            <th>Pickup</th>
            <th>Delivery</th>
            <th>Detention</th>
            <th>Total Pay</th>
            <th>Miles</th>
            <th>Summary</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($shipments): ?>
            <?php foreach ($shipments as $s): ?>
            <tr>
              <td><a href="<?= BASE_PATH ?>/shipment_view.php?id=<?= $s['id'] ?>" class="fw-semibold"><?= $s['id'] ?></a></td>
              <td><?= e($s['order_no'] ?? '') ?></td>
              <?php if ($isSA): ?><td><?= e($s['company_name'] ?? '') ?></td><?php endif; ?>
              <td><?= e($s['driver_name']) ?></td>
              <td><?= e($s['broker_name']) ?></td>
              <td><?= e($s['load_no']) ?></td>
              <td><?= e($s['truck_no']) ?></td>
              <td><?= $s['weight'] ? number_format((float)$s['weight']) : '—' ?></td>
              <td><?= formatDate($s['pickup_date']) ?></td>
              <td><?= formatDate($s['delivery_date']) ?></td>
              <td><?= $s['detention'] ? formatMoney($s['detention']) : '—' ?></td>
              <td class="fw-semibold text-success"><?= formatMoney($s['total_pay']) ?></td>
              <td><?= $s['total_miles'] ? number_format((float)$s['total_miles']) : '—' ?></td>
              <td class="text-truncate" style="max-width:140px" title="<?= e($s['summary'] ?? '') ?>"><?= e($s['summary'] ?? '') ?></td>
              <td><?= statusBadge($s['status']) ?></td>
              <td>
                <div class="d-flex gap-1">
                  <a href="<?= BASE_PATH ?>/shipment_view.php?id=<?= $s['id'] ?>"
                     class="btn btn-xs btn-outline-primary" title="View">
                    <i class="bi bi-eye"></i>
                  </a>
                  <?php if (hasPermission('shipments','can_edit')): ?>
                  <a href="<?= BASE_PATH ?>/shipment_form.php?id=<?= $s['id'] ?>"
                     class="btn btn-xs btn-outline-secondary" title="Edit">
                    <i class="bi bi-pencil"></i>
                  </a>
                  <?php endif; ?>
                  <?php if (hasPermission('shipments','can_delete')): ?>
                  <button class="btn btn-xs btn-outline-danger btn-delete"
                          data-id="<?= $s['id'] ?>" title="Delete">
                    <i class="bi bi-trash"></i>
                  </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="16" class="text-center py-4 text-muted">No shipments found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php if ($pag['totalPages'] > 1): ?>
  <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">
      Showing <?= $pag['offset']+1 ?>–<?= min($pag['offset']+$perPage,$total) ?> of <?= number_format($total) ?> records
    </small>
    <?= paginationHtml($pag, '?' . http_build_query(array_filter(['status'=>$fStatus,'driver'=>$fDriver,'broker'=>$fBroker,'truck'=>$fTruck,'from'=>$fFrom,'to'=>$fTo,'search'=>$fSearch]))) ?>
  </div>
  <?php endif; ?>
</div>

<?php
$extraJs = '
$(function() {
  $(".btn-delete").on("click", function() {
    const id = $(this).data("id");
    Swal.fire({
      title:"Delete Shipment #" + id + "?",
      text:"This cannot be undone.",
      icon:"warning",
      showCancelButton:true,
      confirmButtonColor:"#dc3545",
      confirmButtonText:"Delete"
    }).then(r => {
      if (r.isConfirmed) {
        $.post("' . BASE_PATH . '/shipment_ajax.php", {action:"delete", id:id, csrf_token:"' . generateCsrfToken() . '"})
         .done(res => {
           if (res.ok) location.reload();
           else Swal.fire("Error", res.error, "error");
         });
      }
    });
  });
});
';
include __DIR__ . '/includes/footer.php';
?>
