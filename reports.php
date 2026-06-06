<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
blockSuperAdmin();
guard('reports', 'can_view');

$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();

// Filters
$rType   = trim($_GET['type']   ?? 'summary');
$fFrom   = trim($_GET['from']   ?? date('Y-m-01'));
$fTo     = trim($_GET['to']     ?? date('Y-m-d'));
$fStatus = trim($_GET['status'] ?? '');
$fDriver = trim($_GET['driver'] ?? '');
$fBroker = trim($_GET['broker'] ?? '');

// Base WHERE
$wheres = [];
$params = [];
if (!$isSA) { $wheres[] = 's.company_id = ?'; $params[] = $companyId; }
if ($fFrom)   { $wheres[] = 's.pickup_date >= ?'; $params[] = $fFrom; }
if ($fTo)     { $wheres[] = 's.pickup_date <= ?'; $params[] = $fTo; }
if ($fStatus) { $wheres[] = 's.status = ?'; $params[] = $fStatus; }
if ($fDriver) { $wheres[] = 's.driver_name LIKE ?'; $params[] = "%$fDriver%"; }
if ($fBroker) { $wheres[] = 's.broker_name LIKE ?'; $params[] = "%$fBroker%"; }
$whereSQL = $wheres ? 'WHERE ' . implode(' AND ', $wheres) : '';
$companyJoin = $isSA ? 'LEFT JOIN companies c ON s.company_id = c.id' : '';
$companyCol  = $isSA ? 'c.name AS company_name,' : '';

// ── Report data ───────────────────────────────────────────────
$reportData = [];
$reportTitle = '';
$columns = [];

switch ($rType) {
    case 'summary':
        $reportTitle = 'Summary Report';
        $columns = ['ID','Order #',($isSA?'Company':''),'Driver','Broker','Load #','Truck #','Weight','Pickup','Delivery','Detention','Total Pay','Miles','Summary','Status'];
        $columns = array_filter($columns);
        $stmt = $db->prepare("
            SELECT s.id, s.order_no, {$companyCol} s.driver_name, s.broker_name, s.load_no,
                   s.truck_no, s.weight, s.pickup_date, s.delivery_date, s.detention,
                   s.total_pay, s.total_miles, s.summary, s.status
            FROM shipments s $companyJoin $whereSQL ORDER BY s.id DESC
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();
        break;

    case 'by_driver':
        $reportTitle = 'Shipments by Driver';
        $columns = ['Driver','Shipments','Total Pay','Total Miles','Avg Pay/Load','Avg Miles/Load','Detention'];
        $stmt = $db->prepare("
            SELECT s.driver_name, COUNT(*) AS cnt,
                   COALESCE(SUM(s.total_pay),0) AS total_pay,
                   COALESCE(SUM(s.total_miles),0) AS total_miles,
                   COALESCE(AVG(s.total_pay),0) AS avg_pay,
                   COALESCE(AVG(s.total_miles),0) AS avg_miles,
                   COALESCE(SUM(s.detention),0) AS detention
            FROM shipments s $companyJoin $whereSQL
            GROUP BY s.driver_name ORDER BY total_pay DESC
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();
        break;

    case 'by_broker':
        $reportTitle = 'Shipments by Broker';
        $columns = ['Broker','Shipments','Total Pay','Total Miles','Avg Pay','Detention'];
        $stmt = $db->prepare("
            SELECT s.broker_name, COUNT(*) AS cnt,
                   COALESCE(SUM(s.total_pay),0) AS total_pay,
                   COALESCE(SUM(s.total_miles),0) AS total_miles,
                   COALESCE(AVG(s.total_pay),0) AS avg_pay,
                   COALESCE(SUM(s.detention),0) AS detention
            FROM shipments s $companyJoin $whereSQL
            GROUP BY s.broker_name ORDER BY total_pay DESC
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();
        break;

    case 'by_status':
        $reportTitle = 'Shipments by Status';
        $columns = ['Status','Count','Total Pay','Total Miles','Detention'];
        $stmt = $db->prepare("
            SELECT s.status, COUNT(*) AS cnt,
                   COALESCE(SUM(s.total_pay),0) AS total_pay,
                   COALESCE(SUM(s.total_miles),0) AS total_miles,
                   COALESCE(SUM(s.detention),0) AS detention
            FROM shipments s $companyJoin $whereSQL
            GROUP BY s.status ORDER BY cnt DESC
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();
        break;

    case 'by_truck':
        $reportTitle = 'Shipments by Truck';
        $columns = ['Truck #','Shipments','Total Pay','Total Miles','Avg Pay'];
        $stmt = $db->prepare("
            SELECT s.truck_no, COUNT(*) AS cnt,
                   COALESCE(SUM(s.total_pay),0) AS total_pay,
                   COALESCE(SUM(s.total_miles),0) AS total_miles,
                   COALESCE(AVG(s.total_pay),0) AS avg_pay
            FROM shipments s $companyJoin $whereSQL
            GROUP BY s.truck_no ORDER BY total_pay DESC
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();
        break;

    case 'revenue':
        $reportTitle = 'Monthly Revenue';
        $columns = ['Month','Shipments','Total Pay','Total Miles','Detention','Avg Pay/Load'];
        $monthParams = $params; // no date filter for this one, we group by month
        $revenueWhere = !$isSA ? "WHERE s.company_id=$companyId" : '';
        $stmt = $db->prepare("
            SELECT DATE_FORMAT(s.pickup_date,'%Y-%m') AS month_key,
                   DATE_FORMAT(s.pickup_date,'%b %Y') AS month,
                   COUNT(*) AS cnt,
                   COALESCE(SUM(s.total_pay),0) AS total_pay,
                   COALESCE(SUM(s.total_miles),0) AS total_miles,
                   COALESCE(SUM(s.detention),0) AS detention,
                   COALESCE(AVG(s.total_pay),0) AS avg_pay
            FROM shipments s $companyJoin
            $revenueWhere
            GROUP BY month_key ORDER BY month_key DESC LIMIT 24
        ");
        $stmt->execute([]);
        $reportData = $stmt->fetchAll();
        break;

    case 'detention':
        $reportTitle = 'Detention Report';
        $columns = ['ID','Order #','Driver','Broker','Truck #','Pickup','Delivery','Detention ($)','Status'];
        $det = $params;
        $detWhere = $whereSQL ? $whereSQL . ' AND s.detention > 0' : 'WHERE s.detention > 0';
        if (!$isSA) {
            if (!$wheres) { $detWhere = "WHERE s.company_id = ? AND s.detention > 0"; $det = [$companyId]; }
            else { $detWhere .= ' AND s.detention > 0'; $det = $params; $detWhere = $whereSQL . ' AND s.detention > 0'; }
        }
        // Rebuild cleanly
        $detWheres = array_merge($wheres, ['s.detention > 0']);
        $detSQL    = 'WHERE ' . implode(' AND ', $detWheres);
        $stmt = $db->prepare("
            SELECT s.id, s.order_no, s.driver_name, s.broker_name, s.truck_no,
                   s.pickup_date, s.delivery_date, s.detention, s.status
            FROM shipments s $companyJoin $detSQL
            ORDER BY s.detention DESC
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();
        break;
}

// ── CSV Export ────────────────────────────────────────────────
if (isset($_GET['export']) && hasPermission('reports','can_export')) {
    $rows = [];
    foreach ($reportData as $row) $rows[] = array_values($row);
    exportCsv($rType . '_' . date('Ymd') . '.csv', $columns, $rows);
}

// ── Totals for summary card ───────────────────────────────────
$totals = $db->prepare("
    SELECT COUNT(*) AS cnt,
           COALESCE(SUM(total_pay),0) AS revenue,
           COALESCE(SUM(total_miles),0) AS miles,
           COALESCE(SUM(detention),0) AS detention
    FROM shipments s $companyJoin $whereSQL
");
$totals->execute($params);
$totals = $totals->fetch();

$pageTitle = 'Reports';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h4 class="fw-bold mb-0"><i class="bi bi-bar-chart me-2 text-primary"></i>Reports</h4>
  <?php if (hasPermission('reports','can_export') && $reportData): ?>
  <a href="?<?= http_build_query(array_merge($_GET, ['export'=>'1'])) ?>"
     class="btn btn-sm btn-outline-success">
    <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
  </a>
  <?php endif; ?>
</div>

<!-- Sidebar + Content layout -->
<div class="row g-3">
  <!-- Report types sidebar -->
  <div class="col-lg-2">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold small border-0">Report Type</div>
      <div class="list-group list-group-flush rounded-bottom">
        <?php
        $reportTypes = [
            'summary'    => ['icon'=>'bi-table',          'label'=>'Summary'],
            'by_driver'  => ['icon'=>'bi-person-badge',   'label'=>'By Driver'],
            'by_broker'  => ['icon'=>'bi-building',       'label'=>'By Broker'],
            'by_status'  => ['icon'=>'bi-tags',           'label'=>'By Status'],
            'by_truck'   => ['icon'=>'bi-truck',          'label'=>'By Truck'],
            'revenue'    => ['icon'=>'bi-currency-dollar','label'=>'Revenue'],
            'detention'  => ['icon'=>'bi-clock-history',  'label'=>'Detention'],
        ];
        foreach ($reportTypes as $key => $rt):
          $active = $rType === $key ? ' active' : '';
          $qs = http_build_query(array_merge($_GET, ['type' => $key]));
        ?>
        <a href="?<?= $qs ?>" class="list-group-item list-group-item-action<?= $active ?> py-2 small">
          <i class="bi <?= $rt['icon'] ?> me-2"></i><?= $rt['label'] ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Main report area -->
  <div class="col-lg-10">
    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
          <input type="hidden" name="type" value="<?= e($rType) ?>">
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">From</label>
            <input type="date" name="from" class="form-control form-control-sm" value="<?= e($fFrom) ?>">
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">To</label>
            <input type="date" name="to" class="form-control form-control-sm" value="<?= e($fTo) ?>">
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">
              <option value="">All</option>
              <?php foreach (getStatuses() as $st): ?>
                <option value="<?= e($st) ?>" <?= $fStatus===$st?'selected':'' ?>><?= e($st) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Driver</label>
            <input type="text" name="driver" class="form-control form-control-sm" value="<?= e($fDriver) ?>">
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Broker</label>
            <input type="text" name="broker" class="form-control form-control-sm" value="<?= e($fBroker) ?>">
          </div>
          <div class="col-6 col-md-2 d-flex gap-1 align-items-end">
            <button type="submit" class="btn btn-primary btn-sm flex-fill">Apply</button>
            <a href="?type=<?= e($rType) ?>" class="btn btn-outline-secondary btn-sm">
              <i class="bi bi-x"></i>
            </a>
          </div>
        </form>
      </div>
    </div>

    <!-- Summary cards -->
    <div class="row g-2 mb-3">
      <?php
      $summaryCards = [
        ['label'=>'Shipments',     'value'=>number_format((int)$totals['cnt']),         'icon'=>'bi-truck',            'color'=>'primary'],
        ['label'=>'Total Revenue', 'value'=>formatMoney($totals['revenue']),             'icon'=>'bi-currency-dollar',  'color'=>'success'],
        ['label'=>'Total Miles',   'value'=>number_format((float)$totals['miles']),      'icon'=>'bi-speedometer2',     'color'=>'info'],
        ['label'=>'Detention',     'value'=>formatMoney($totals['detention']),            'icon'=>'bi-clock',            'color'=>'warning'],
      ];
      foreach ($summaryCards as $sc):
      ?>
      <div class="col-6 col-md-3">
        <div class="card border-0 bg-<?= $sc['color'] ?> bg-opacity-10 border-start border-3 border-<?= $sc['color'] ?>">
          <div class="card-body py-2 px-3 d-flex align-items-center gap-2">
            <i class="bi <?= $sc['icon'] ?> fs-4 text-<?= $sc['color'] ?>"></i>
            <div>
              <div class="fw-bold"><?= $sc['value'] ?></div>
              <div class="small text-muted"><?= $sc['label'] ?></div>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Report table -->
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold border-0">
        <i class="bi bi-table me-2 text-primary"></i><?= e($reportTitle) ?>
        <span class="text-muted fw-normal small ms-2"><?= $fFrom ?> to <?= $fTo ?></span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small" id="reportTable">
            <thead class="table-dark">
              <tr>
                <?php foreach ($columns as $col): ?><th><?= e($col) ?></th><?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php if ($reportData): ?>
                <?php foreach ($reportData as $row): ?>
                <tr>
                  <?php
                  $vals = array_values($row);
                  foreach ($vals as $i => $v):
                    // Format known money/date fields
                    $col = strtolower($columns[$i] ?? '');
                    if (str_contains($col,'pay') || str_contains($col,'detention') || str_contains($col,'revenue') || str_contains($col,'avg pay'))
                      $v = is_numeric($v) ? formatMoney((float)$v) : e((string)$v);
                    elseif (str_contains($col,'date') || str_contains($col,'month'))
                      $v = is_numeric(substr((string)$v, 0, 1)) && strlen((string)$v) > 5 ? formatDate((string)$v) : e((string)$v);
                    elseif ($col === 'status')
                      $v = statusBadge((string)$v);
                    elseif (str_contains($col,'miles') && is_numeric($v))
                      $v = number_format((float)$v);
                    else
                      $v = e((string)$v);
                  ?>
                  <td><?= $v ?></td>
                  <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="<?= count($columns) ?>" class="text-center py-4 text-muted">No data found for the selected filters.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php
$extraJs = '$("#reportTable").DataTable({pageLength:50, dom:"Bfrtip", buttons:["copy","csv","excel","print"], order:[[0,"desc"]}});';
include __DIR__ . '/includes/footer.php';
?>
