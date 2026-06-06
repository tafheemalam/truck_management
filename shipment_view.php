<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
blockSuperAdmin();
guard('shipments', 'can_view');

$id        = (int)($_GET['id'] ?? 0);
$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();

$stmt = $db->prepare("
    SELECT s.*, c.name AS company_name,
           u.first_name AS created_fname, u.last_name AS created_lname,
           a.first_name AS assigned_fname, a.last_name AS assigned_lname
    FROM shipments s
    LEFT JOIN companies c ON s.company_id = c.id
    LEFT JOIN users u ON s.created_by = u.id
    LEFT JOIN users a ON s.assigned_to = a.id
    WHERE s.id = ?
    " . (!$isSA ? " AND s.company_id = $companyId" : "")
);
$stmt->execute([$id]);
$s = $stmt->fetch();
if (!$s) {
    setFlash('error', 'Shipment not found.');
    redirect(BASE_PATH . '/shipments.php');
}

// Status history
$history = $db->prepare("
    SELECT h.*, u.first_name, u.last_name
    FROM shipment_status_history h
    LEFT JOIN users u ON h.changed_by = u.id
    WHERE h.shipment_id = ?
    ORDER BY h.changed_at DESC
");
$history->execute([$id]);
$history = $history->fetchAll();

// Handle status update via POST (quick change from view)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_status'])) {
    guard('shipments', 'can_edit');
    validateCsrf();
    $newStatus = trim($_POST['new_status']);
    if (in_array($newStatus, getStatuses())) {
        $db->prepare("UPDATE shipments SET status=? WHERE id=?")
           ->execute([$newStatus, $id]);
        $db->prepare("INSERT INTO shipment_status_history (shipment_id,old_status,new_status,changed_by,notes) VALUES(?,?,?,?,?)")
           ->execute([$id, $s['status'], $newStatus, currentUserId(), trim($_POST['status_note'] ?? '')]);
        logActivity(currentUserId(), $s['company_id'], 'status_change', 'shipment', $id, "$s[status] → $newStatus");
        setFlash('success', 'Status updated to ' . $newStatus . '.');
        redirect(BASE_PATH . '/shipment_view.php?id=' . $id);
    }
}

$pageTitle = 'Shipment #' . $id;
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
  <div class="d-flex align-items-center gap-3">
    <a href="<?= BASE_PATH ?>/shipments.php" class="btn btn-sm btn-outline-secondary">
      <i class="bi bi-arrow-left"></i>
    </a>
    <div>
      <h4 class="fw-bold mb-0">Shipment #<?= $s['id'] ?></h4>
      <small class="text-muted">Created <?= formatDate($s['created_at']) ?><?= $s['company_name'] ? ' · ' . e($s['company_name']) : '' ?></small>
    </div>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if (hasPermission('shipments','can_export')): ?>
    <a href="<?= BASE_PATH ?>/export.php?type=single&id=<?= $id ?>" class="btn btn-sm btn-outline-success">
      <i class="bi bi-file-earmark-pdf me-1"></i>Print / Export
    </a>
    <?php endif; ?>
    <?php if (hasPermission('shipments','can_edit')): ?>
    <a href="<?= BASE_PATH ?>/shipment_form.php?id=<?= $id ?>" class="btn btn-sm btn-primary">
      <i class="bi bi-pencil me-1"></i>Edit
    </a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-4">
  <!-- Main details -->
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white fw-semibold border-0 d-flex justify-content-between align-items-center">
        <span><i class="bi bi-info-circle me-2 text-primary"></i>Shipment Details</span>
        <?= statusBadge($s['status']) ?>
      </div>
      <div class="card-body">
        <dl class="row mb-0">
          <dt class="col-sm-4 text-muted">Order Number</dt><dd class="col-sm-8"><?= e($s['order_no'] ?: '—') ?></dd>
          <dt class="col-sm-4 text-muted">Driver</dt>      <dd class="col-sm-8"><?= e($s['driver_name']) ?></dd>
          <dt class="col-sm-4 text-muted">Broker</dt>      <dd class="col-sm-8"><?= e($s['broker_name']) ?></dd>
          <dt class="col-sm-4 text-muted">Load #</dt>      <dd class="col-sm-8"><?= e($s['load_no']) ?></dd>
          <dt class="col-sm-4 text-muted">Truck #</dt>     <dd class="col-sm-8"><?= e($s['truck_no']) ?></dd>
          <dt class="col-sm-4 text-muted">Trailer #</dt>   <dd class="col-sm-8"><?= e($s['trailer_no'] ?: '—') ?></dd>
          <dt class="col-sm-4 text-muted">Weight</dt>      <dd class="col-sm-8"><?= $s['weight'] ? number_format((float)$s['weight']) . ' lbs' : '—' ?></dd>
          <dt class="col-sm-4 text-muted">Pickup Date</dt> <dd class="col-sm-8"><?= formatDate($s['pickup_date']) ?></dd>
          <dt class="col-sm-4 text-muted">Delivery Date</dt><dd class="col-sm-8"><?= formatDate($s['delivery_date']) ?></dd>
          <dt class="col-sm-4 text-muted">Pickup Location</dt><dd class="col-sm-8"><?= e($s['pickup_location'] ?: '—') ?></dd>
          <dt class="col-sm-4 text-muted">Delivery Location</dt><dd class="col-sm-8"><?= e($s['delivery_location'] ?: '—') ?></dd>
          <dt class="col-sm-4 text-muted">Route Summary</dt><dd class="col-sm-8"><?= e($s['summary'] ?: '—') ?></dd>
          <?php if ($s['description']): ?>
          <dt class="col-sm-4 text-muted">Notes</dt>
          <dd class="col-sm-8"><div style="white-space:pre-wrap"><?= e($s['description']) ?></div></dd>
          <?php endif; ?>
          <dt class="col-sm-4 text-muted">Created By</dt>
          <dd class="col-sm-8"><?= e(trim($s['created_fname'] . ' ' . $s['created_lname']) ?: '—') ?></dd>
          <dt class="col-sm-4 text-muted">Assigned To</dt>
          <dd class="col-sm-8"><?= e(trim($s['assigned_fname'] . ' ' . $s['assigned_lname']) ?: '—') ?></dd>
          <dt class="col-sm-4 text-muted">Last Updated</dt>
          <dd class="col-sm-8"><?= formatDate($s['updated_at'] ?? $s['created_at']) ?></dd>
        </dl>
      </div>
    </div>

    <!-- Status history -->
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold border-0">
        <i class="bi bi-clock-history me-2 text-primary"></i>Status History
      </div>
      <div class="card-body p-0">
        <div class="timeline p-3">
          <?php foreach ($history as $h): ?>
          <div class="timeline-item d-flex gap-3 mb-3">
            <div class="timeline-dot mt-1">
              <div class="bg-primary rounded-circle" style="width:10px;height:10px"></div>
            </div>
            <div class="flex-grow-1">
              <div class="d-flex justify-content-between align-items-start flex-wrap gap-1">
                <div>
                  <?php if ($h['old_status']): ?>
                    <span class="badge text-bg-secondary"><?= e($h['old_status']) ?></span>
                    <i class="bi bi-arrow-right mx-1 text-muted small"></i>
                  <?php endif; ?>
                  <?= statusBadge($h['new_status']) ?>
                  <?php if ($h['notes']): ?>
                    <small class="text-muted ms-2">"<?= e($h['notes']) ?>"</small>
                  <?php endif; ?>
                </div>
                <small class="text-muted">
                  <?= e(trim($h['first_name'] . ' ' . $h['last_name']) ?: 'System') ?>
                  · <?= formatDate($h['changed_at']) ?>
                </small>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Right: financials + quick status -->
  <div class="col-lg-4">
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white fw-semibold border-0">
        <i class="bi bi-cash-stack me-2 text-success"></i>Financials
      </div>
      <div class="card-body">
        <div class="d-flex justify-content-between border-bottom py-2">
          <span class="text-muted">Total Pay</span>
          <strong class="text-success fs-5"><?= formatMoney($s['total_pay']) ?></strong>
        </div>
        <div class="d-flex justify-content-between border-bottom py-2">
          <span class="text-muted">Detention</span>
          <strong><?= formatMoney($s['detention']) ?></strong>
        </div>
        <div class="d-flex justify-content-between py-2">
          <span class="text-muted">Total Miles</span>
          <strong><?= $s['total_miles'] ? number_format((float)$s['total_miles']) : '—' ?></strong>
        </div>
        <?php if ($s['total_pay'] && $s['total_miles'] && (float)$s['total_miles'] > 0): ?>
        <div class="d-flex justify-content-between border-top pt-2">
          <span class="text-muted">Revenue/Mile</span>
          <strong><?= formatMoney((float)$s['total_pay'] / (float)$s['total_miles']) ?></strong>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if (hasPermission('shipments','can_edit')): ?>
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold border-0">
        <i class="bi bi-arrow-repeat me-2 text-primary"></i>Update Status
      </div>
      <div class="card-body">
        <form method="post">
          <?= csrfField() ?>
          <div class="mb-3">
            <label class="form-label fw-semibold">New Status</label>
            <select name="new_status" class="form-select" required>
              <?php foreach (getStatuses() as $st): ?>
                <option value="<?= e($st) ?>" <?= $s['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Note (optional)</label>
            <input type="text" name="status_note" class="form-control" placeholder="Reason for change...">
          </div>
          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-check-circle me-2"></i>Update Status
          </button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
