<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
blockSuperAdmin();

$id   = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;

if ($isEdit) {
    guard('shipments', 'can_edit');
} else {
    guard('shipments', 'can_add');
}

$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();

$shipment = [];
if ($isEdit) {
    $stmt = $db->prepare("SELECT * FROM shipments WHERE id = ?" . (!$isSA ? " AND company_id = $companyId" : ""));
    $stmt->execute([$id]);
    $shipment = $stmt->fetch();
    if (!$shipment) {
        setFlash('error', 'Shipment not found or access denied.');
        redirect(BASE_PATH . '/shipments.php');
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $f = [
        'order_no'          => trim($_POST['order_no']          ?? ''),
        'driver_name'       => trim($_POST['driver_name']       ?? ''),
        'broker_name'       => trim($_POST['broker_name']       ?? ''),
        'load_no'           => trim($_POST['load_no']           ?? ''),
        'truck_no'          => trim($_POST['truck_no']          ?? ''),
        'trailer_no'        => trim($_POST['trailer_no']        ?? ''),
        'weight'            => trim($_POST['weight']            ?? ''),
        'pickup_date'       => trim($_POST['pickup_date']       ?? ''),
        'delivery_date'     => trim($_POST['delivery_date']     ?? ''),
        'pickup_location'   => trim($_POST['pickup_location']   ?? ''),
        'delivery_location' => trim($_POST['delivery_location'] ?? ''),
        'detention'         => trim($_POST['detention']         ?? '0'),
        'total_pay'         => trim($_POST['total_pay']         ?? ''),
        'total_miles'       => trim($_POST['total_miles']       ?? ''),
        'summary'           => trim($_POST['summary']           ?? ''),
        'description'       => trim($_POST['description']       ?? ''),
        'status'            => trim($_POST['status']            ?? 'Open'),
        'assigned_to'       => (int)($_POST['assigned_to']      ?? 0),
    ];

    if (!$f['driver_name']) $errors[] = 'Driver name is required.';
    if (!$f['broker_name']) $errors[] = 'Broker name is required.';
    if (!$f['load_no'])     $errors[] = 'Load number is required.';
    if (!$f['truck_no'])    $errors[] = 'Truck number is required.';
    if ($f['total_pay'] !== '' && !is_numeric($f['total_pay']))  $errors[] = 'Total Pay must be a number.';
    if ($f['total_miles'] !== '' && !is_numeric($f['total_miles'])) $errors[] = 'Total Miles must be a number.';
    if (!in_array($f['status'], getStatuses())) $errors[] = 'Invalid status.';

    // Company
    if ($isSA) {
        $cid = (int)($_POST['company_id'] ?? 0);
        if (!$cid) $errors[] = 'Company is required.';
    } else {
        $cid = $companyId;
    }

    if (!$errors) {
        $values = [
            $cid,
            $f['order_no']    ?: null,
            $f['driver_name'],
            $f['broker_name'],
            $f['load_no'],
            $f['truck_no'],
            $f['trailer_no']  ?: null,
            $f['weight']      !== '' ? (float)$f['weight']      : null,
            $f['pickup_date']       ?: null,
            $f['delivery_date']     ?: null,
            $f['pickup_location']   ?: null,
            $f['delivery_location'] ?: null,
            (float)($f['detention'] ?: 0),
            $f['total_pay']   !== '' ? (float)$f['total_pay']   : null,
            $f['total_miles'] !== '' ? (float)$f['total_miles'] : null,
            $f['summary']     ?: null,
            $f['description'] ?: null,
            $f['status'],
            $f['assigned_to'] ?: null,
        ];

        if ($isEdit) {
            $oldStatus = $shipment['status'];
            $values[]  = $id;
            $db->prepare("
                UPDATE shipments SET
                  company_id=?, order_no=?, driver_name=?, broker_name=?, load_no=?,
                  truck_no=?, trailer_no=?, weight=?, pickup_date=?, delivery_date=?,
                  pickup_location=?, delivery_location=?, detention=?, total_pay=?,
                  total_miles=?, summary=?, description=?, status=?, assigned_to=?
                WHERE id=?
            ")->execute($values);

            if ($oldStatus !== $f['status']) {
                $db->prepare("
                    INSERT INTO shipment_status_history (shipment_id, old_status, new_status, changed_by)
                    VALUES (?,?,?,?)
                ")->execute([$id, $oldStatus, $f['status'], currentUserId()]);
            }
            logActivity(currentUserId(), $cid, 'edit_shipment', 'shipment', $id);
            setFlash('success', 'Shipment updated successfully.');
        } else {
            $values[] = currentUserId();
            $db->prepare("
                INSERT INTO shipments
                  (company_id, order_no, driver_name, broker_name, load_no,
                   truck_no, trailer_no, weight, pickup_date, delivery_date,
                   pickup_location, delivery_location, detention, total_pay,
                   total_miles, summary, description, status, assigned_to, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ")->execute($values);
            $newId = (int)$db->lastInsertId();

            $db->prepare("
                INSERT INTO shipment_status_history (shipment_id, old_status, new_status, changed_by)
                VALUES (?,NULL,?,?)
            ")->execute([$newId, $f['status'], currentUserId()]);

            logActivity(currentUserId(), $cid, 'create_shipment', 'shipment', $newId);
            setFlash('success', 'Shipment created successfully.');
        }
        redirect(BASE_PATH . '/shipments.php');
    }
}

// Company list for SA
$companies = $isSA
    ? $db->query("SELECT id, name FROM companies WHERE status IN ('active','trial') ORDER BY name")->fetchAll()
    : [];

// Users for "assigned to"
$assignableUsers = $db->prepare(
    "SELECT id, first_name, last_name FROM users WHERE status='active'" .
    ($isSA ? '' : " AND company_id = $companyId") . " ORDER BY first_name"
);
$assignableUsers->execute();
$assignableUsers = $assignableUsers->fetchAll();

$pageTitle = $isEdit ? 'Edit Shipment #' . $id : 'New Shipment';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex align-items-center gap-3 mb-4">
  <a href="<?= BASE_PATH ?>/shipments.php" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left"></i>
  </a>
  <h4 class="fw-bold mb-0"><?= $isEdit ? "Edit Shipment #$id" : 'New Shipment' ?></h4>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger">
  <ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>

<form method="post" novalidate>
  <?= csrfField() ?>
  <div class="row g-4">
    <!-- Left column -->
    <div class="col-lg-8">
      <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold border-0">
          <i class="bi bi-info-circle me-2 text-primary"></i>Shipment Details
        </div>
        <div class="card-body">
          <div class="row g-3">
            <?php if ($isSA): ?>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Company *</label>
              <select name="company_id" class="form-select" required>
                <option value="">Select Company</option>
                <?php foreach ($companies as $c): ?>
                  <option value="<?= $c['id'] ?>" <?= ($shipment['company_id'] ?? '') == $c['id'] ? 'selected' : '' ?>>
                    <?= e($c['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php endif; ?>

            <div class="col-md-6">
              <label class="form-label fw-semibold">Order Number</label>
              <input type="text" name="order_no" class="form-control"
                     value="<?= e($shipment['order_no'] ?? $_POST['order_no'] ?? '') ?>">
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold">Driver Name *</label>
              <input type="text" name="driver_name" class="form-control" required
                     value="<?= e($shipment['driver_name'] ?? $_POST['driver_name'] ?? '') ?>">
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold">Broker Name *</label>
              <input type="text" name="broker_name" class="form-control" required
                     value="<?= e($shipment['broker_name'] ?? $_POST['broker_name'] ?? '') ?>">
            </div>

            <div class="col-md-4">
              <label class="form-label fw-semibold">Load Number *</label>
              <input type="text" name="load_no" class="form-control" required
                     value="<?= e($shipment['load_no'] ?? $_POST['load_no'] ?? '') ?>">
            </div>

            <div class="col-md-4">
              <label class="form-label fw-semibold">Truck Number *</label>
              <input type="text" name="truck_no" class="form-control" required
                     value="<?= e($shipment['truck_no'] ?? $_POST['truck_no'] ?? '') ?>">
            </div>

            <div class="col-md-4">
              <label class="form-label fw-semibold">Trailer Number</label>
              <input type="text" name="trailer_no" class="form-control"
                     value="<?= e($shipment['trailer_no'] ?? $_POST['trailer_no'] ?? '') ?>">
            </div>

            <div class="col-md-4">
              <label class="form-label fw-semibold">Weight (lbs)</label>
              <input type="number" step="0.01" name="weight" class="form-control"
                     value="<?= e($shipment['weight'] ?? $_POST['weight'] ?? '') ?>">
            </div>

            <div class="col-md-4">
              <label class="form-label fw-semibold">Pickup Date</label>
              <input type="date" name="pickup_date" class="form-control"
                     value="<?= e($shipment['pickup_date'] ?? $_POST['pickup_date'] ?? '') ?>">
            </div>

            <div class="col-md-4">
              <label class="form-label fw-semibold">Delivery Date</label>
              <input type="date" name="delivery_date" class="form-control"
                     value="<?= e($shipment['delivery_date'] ?? $_POST['delivery_date'] ?? '') ?>">
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold">Pickup Location</label>
              <input type="text" name="pickup_location" class="form-control"
                     placeholder="City, ST"
                     value="<?= e($shipment['pickup_location'] ?? $_POST['pickup_location'] ?? '') ?>">
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold">Delivery Location</label>
              <input type="text" name="delivery_location" class="form-control"
                     placeholder="City, ST"
                     value="<?= e($shipment['delivery_location'] ?? $_POST['delivery_location'] ?? '') ?>">
            </div>

            <div class="col-12">
              <label class="form-label fw-semibold">Summary (Route)</label>
              <input type="text" name="summary" class="form-control"
                     placeholder="e.g. Minster, OH – Mankato, MN"
                     value="<?= e($shipment['summary'] ?? $_POST['summary'] ?? '') ?>">
            </div>

            <div class="col-12">
              <label class="form-label fw-semibold">Description / Notes</label>
              <textarea name="description" class="form-control" rows="3"><?= e($shipment['description'] ?? $_POST['description'] ?? '') ?></textarea>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Right column -->
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold border-0">
          <i class="bi bi-cash-stack me-2 text-success"></i>Financial & Status
        </div>
        <div class="card-body">
          <div class="mb-3">
            <label class="form-label fw-semibold">Detention ($)</label>
            <div class="input-group">
              <span class="input-group-text">$</span>
              <input type="number" step="0.01" name="detention" class="form-control"
                     value="<?= e($shipment['detention'] ?? $_POST['detention'] ?? '0') ?>">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Total Pay ($) *</label>
            <div class="input-group">
              <span class="input-group-text">$</span>
              <input type="number" step="0.01" name="total_pay" class="form-control"
                     value="<?= e($shipment['total_pay'] ?? $_POST['total_pay'] ?? '') ?>">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Total Miles *</label>
            <input type="number" step="0.1" name="total_miles" class="form-control"
                   value="<?= e($shipment['total_miles'] ?? $_POST['total_miles'] ?? '') ?>">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Status *</label>
            <select name="status" class="form-select" required>
              <?php foreach (getStatuses() as $st): ?>
                <option value="<?= e($st) ?>"
                  <?= ($shipment['status'] ?? 'Open') === $st ? 'selected' : '' ?>>
                  <?= e($st) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Assigned To</label>
            <select name="assigned_to" class="form-select">
              <option value="">Unassigned</option>
              <?php foreach ($assignableUsers as $u): ?>
                <option value="<?= $u['id'] ?>"
                  <?= ($shipment['assigned_to'] ?? 0) == $u['id'] ? 'selected' : '' ?>>
                  <?= e($u['first_name'] . ' ' . $u['last_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <div class="d-grid gap-2">
        <button type="submit" class="btn btn-primary btn-lg fw-semibold">
          <i class="bi bi-<?= $isEdit ? 'save' : 'plus-circle' ?> me-2"></i>
          <?= $isEdit ? 'Save Changes' : 'Create Shipment' ?>
        </button>
        <a href="<?= BASE_PATH ?>/shipments.php" class="btn btn-outline-secondary">Cancel</a>
      </div>
    </div>
  </div>
</form>

<?php include __DIR__ . '/includes/footer.php'; ?>
