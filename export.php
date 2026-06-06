<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
guard('shipments', 'can_export');

$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();
$type      = $_GET['type'] ?? 'shipments';

if ($type === 'single') {
    // Print-friendly single shipment
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $db->prepare("SELECT s.*, c.name AS company_name FROM shipments s LEFT JOIN companies c ON s.company_id=c.id WHERE s.id=?" . (!$isSA ? " AND s.company_id=$companyId" : ""));
    $stmt->execute([$id]);
    $s = $stmt->fetch();
    if (!$s) die('Not found.');
    $history = $db->prepare("SELECT h.*,u.first_name,u.last_name FROM shipment_status_history h LEFT JOIN users u ON h.changed_by=u.id WHERE h.shipment_id=? ORDER BY h.changed_at")->execute([$id]) ? $db->query("SELECT h.*,u.first_name,u.last_name FROM shipment_status_history h LEFT JOIN users u ON h.changed_by=u.id WHERE h.shipment_id=$id ORDER BY h.changed_at")->fetchAll() : [];
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Shipment #<?= $s['id'] ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<style>
  @media print { .no-print { display:none!important; } body { font-size:13px; } }
  body { padding:20px; }
</style>
</head>
<body>
<div class="no-print mb-3">
  <button onclick="window.print()" class="btn btn-primary btn-sm">
    <i class="bi bi-printer me-1"></i>Print
  </button>
  <a href="javascript:history.back()" class="btn btn-outline-secondary btn-sm ms-2">Back</a>
</div>
<div class="text-center mb-4">
  <h3 class="fw-bold">TruckTracker</h3>
  <h5>Shipment #<?= $s['id'] ?></h5>
  <?php if ($s['company_name']): ?>
    <p class="text-muted"><?= e($s['company_name']) ?></p>
  <?php endif; ?>
</div>
<div class="row mb-3">
  <div class="col-6">
    <table class="table table-sm table-bordered">
      <tr><th>Order #</th><td><?= e($s['order_no'] ?: '—') ?></td></tr>
      <tr><th>Driver</th><td><?= e($s['driver_name']) ?></td></tr>
      <tr><th>Broker</th><td><?= e($s['broker_name']) ?></td></tr>
      <tr><th>Load #</th><td><?= e($s['load_no']) ?></td></tr>
      <tr><th>Truck #</th><td><?= e($s['truck_no']) ?></td></tr>
      <tr><th>Trailer #</th><td><?= e($s['trailer_no'] ?: '—') ?></td></tr>
      <tr><th>Weight</th><td><?= $s['weight'] ? number_format((float)$s['weight']) . ' lbs' : '—' ?></td></tr>
    </table>
  </div>
  <div class="col-6">
    <table class="table table-sm table-bordered">
      <tr><th>Pickup Date</th><td><?= formatDate($s['pickup_date']) ?></td></tr>
      <tr><th>Delivery Date</th><td><?= formatDate($s['delivery_date']) ?></td></tr>
      <tr><th>Pickup</th><td><?= e($s['pickup_location'] ?: '—') ?></td></tr>
      <tr><th>Delivery</th><td><?= e($s['delivery_location'] ?: '—') ?></td></tr>
      <tr><th>Total Pay</th><td class="fw-bold text-success"><?= formatMoney($s['total_pay']) ?></td></tr>
      <tr><th>Total Miles</th><td><?= $s['total_miles'] ? number_format((float)$s['total_miles']) : '—' ?></td></tr>
      <tr><th>Detention</th><td><?= formatMoney($s['detention']) ?></td></tr>
    </table>
  </div>
</div>
<p><strong>Status:</strong> <?= e($s['status']) ?> &nbsp;|&nbsp; <strong>Route:</strong> <?= e($s['summary'] ?: '—') ?></p>
<?php if ($s['description']): ?><p><strong>Notes:</strong> <?= e($s['description']) ?></p><?php endif; ?>
<h6 class="mt-4">Status History</h6>
<table class="table table-sm table-bordered">
  <thead><tr><th>Date</th><th>From</th><th>To</th><th>By</th></tr></thead>
  <tbody>
  <?php foreach ($history as $h): ?>
    <tr><td><?= formatDate($h['changed_at']) ?></td><td><?= e($h['old_status'] ?: '—') ?></td><td><?= e($h['new_status']) ?></td><td><?= e(trim($h['first_name'].' '.$h['last_name'])?:'System') ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<div class="text-muted small mt-4">Generated: <?= date('m/d/Y H:i') ?> | <?= APP_NAME ?></div>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</body>
</html>
<?php
    exit;
}

// ── CSV bulk export ───────────────────────────────────────────
$wheres = [];
$params = [];
if (!$isSA) { $wheres[] = 's.company_id=?'; $params[] = $companyId; }
foreach (['status','driver','broker','truck','from','to','search'] as $f) {
    $v = trim($_GET[$f] ?? '');
    if (!$v) continue;
    switch ($f) {
        case 'status': $wheres[] = 's.status=?';          $params[] = $v; break;
        case 'driver': $wheres[] = 's.driver_name LIKE ?'; $params[] = "%$v%"; break;
        case 'broker': $wheres[] = 's.broker_name LIKE ?'; $params[] = "%$v%"; break;
        case 'truck':  $wheres[] = 's.truck_no LIKE ?';    $params[] = "%$v%"; break;
        case 'from':   $wheres[] = 's.pickup_date >= ?';   $params[] = $v; break;
        case 'to':     $wheres[] = 's.pickup_date <= ?';   $params[] = $v; break;
        case 'search': $wheres[] = '(s.order_no LIKE ? OR s.load_no LIKE ? OR s.summary LIKE ?)';
                       $params = array_merge($params, ["%$v%","%$v%","%$v%"]); break;
    }
}
$whereSQL = $wheres ? 'WHERE '.implode(' AND ',$wheres) : '';
$companyCol = $isSA ? 'c.name AS company_name,' : '';
$companyJoin = $isSA ? 'LEFT JOIN companies c ON s.company_id=c.id' : '';

$stmt = $db->prepare("
    SELECT s.id, s.order_no, {$companyCol} s.driver_name, s.broker_name, s.load_no,
           s.truck_no, s.trailer_no, s.weight, s.pickup_date, s.delivery_date,
           s.pickup_location, s.delivery_location, s.detention, s.total_pay, s.total_miles,
           s.summary, s.status, s.created_at
    FROM shipments s $companyJoin $whereSQL
    ORDER BY s.id DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$headers = ['ID','Order #'];
if ($isSA) $headers[] = 'Company';
array_push($headers,'Driver','Broker','Load #','Truck #','Trailer #','Weight','Pickup Date','Delivery Date',
           'Pickup Location','Delivery Location','Detention','Total Pay','Total Miles','Summary','Status','Created');

$csvRows = [];
foreach ($rows as $r) {
    $row = [$r['id'], $r['order_no'] ?? ''];
    if ($isSA) $row[] = $r['company_name'] ?? '';
    array_push($row,
        $r['driver_name'], $r['broker_name'], $r['load_no'],
        $r['truck_no'], $r['trailer_no'] ?? '', $r['weight'] ?? '',
        $r['pickup_date'] ?? '', $r['delivery_date'] ?? '',
        $r['pickup_location'] ?? '', $r['delivery_location'] ?? '',
        $r['detention'] ?? '0', $r['total_pay'] ?? '', $r['total_miles'] ?? '',
        $r['summary'] ?? '', $r['status'], $r['created_at']
    );
    $csvRows[] = $row;
}

exportCsv('shipments_' . date('Ymd_His') . '.csv', $headers, $csvRows);
