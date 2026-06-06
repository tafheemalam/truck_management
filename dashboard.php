<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
if (isSuperAdmin()) redirect(BASE_PATH . '/superadmin/index.php');

$db        = getDB();
$user      = currentUser();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();

// ── Stats ─────────────────────────────────────────────────────
$where    = $isSA ? '' : 'WHERE s.company_id = ' . (int)$companyId;
$whereAnd = $isSA ? 'WHERE' : 'AND';

// Active shipments (non-terminal statuses)
$activeStatuses = "'Open','Dispatched','Shipper','On Route','Empty','Receiver','Trailer'";
$stmtActive = $db->query("SELECT COUNT(*) FROM shipments s $where " .
    ($where ? "AND" : "WHERE") . " s.status IN ($activeStatuses)");
$activeCount = $stmtActive->fetchColumn();

// Completed this month
$stmtMonth = $db->query("SELECT COUNT(*) FROM shipments s $where " .
    ($where ? "AND" : "WHERE") .
    " s.status = 'Invoice Paid' AND MONTH(s.updated_at)=MONTH(NOW()) AND YEAR(s.updated_at)=YEAR(NOW())");
$monthCount = $stmtMonth->fetchColumn();

// Total revenue this month
$stmtRev = $db->query("SELECT COALESCE(SUM(total_pay),0) FROM shipments s $where " .
    ($where ? "AND" : "WHERE") .
    " MONTH(s.created_at)=MONTH(NOW()) AND YEAR(s.created_at)=YEAR(NOW())");
$monthRevenue = (float)$stmtRev->fetchColumn();

// Pending invoices
$stmtInv = $db->query("SELECT COUNT(*) FROM shipments s $where " .
    ($where ? "AND" : "WHERE") . " s.status = 'Invoice Sent'");
$pendingInvoices = $stmtInv->fetchColumn();

// Detention charges
$stmtDet = $db->query("SELECT COALESCE(SUM(detention),0) FROM shipments s $where " .
    ($where ? "AND" : "WHERE") .
    " MONTH(s.created_at)=MONTH(NOW()) AND YEAR(s.created_at)=YEAR(NOW())");
$detentionMonth = (float)$stmtDet->fetchColumn();

// Status distribution for pie chart
$stmtPie = $db->query("SELECT status, COUNT(*) as cnt FROM shipments s $where GROUP BY status ORDER BY cnt DESC");
$statusData = $stmtPie->fetchAll();

// Monthly shipments for bar chart (last 6 months)
$monthlyData = $db->query("
    SELECT DATE_FORMAT(created_at,'%b %Y') as label,
           COUNT(*) as cnt,
           COALESCE(SUM(total_pay),0) as revenue
    FROM shipments s $where
    GROUP BY YEAR(created_at), MONTH(created_at)
    ORDER BY YEAR(created_at), MONTH(created_at) DESC
    LIMIT 6
")->fetchAll();
$monthlyData = array_reverse($monthlyData);

// Recent activity
$recentQ = $isSA
    ? "SELECT s.id, s.summary, s.status, s.updated_at,
              u.first_name, u.last_name, c.name as company_name
       FROM shipments s
       LEFT JOIN users u ON s.created_by = u.id
       LEFT JOIN companies c ON s.company_id = c.id
       ORDER BY s.updated_at DESC LIMIT 8"
    : "SELECT s.id, s.summary, s.status, s.updated_at,
              u.first_name, u.last_name
       FROM shipments s
       LEFT JOIN users u ON s.created_by = u.id
       WHERE s.company_id = $companyId
       ORDER BY s.updated_at DESC LIMIT 8";
$recentShipments = $db->query($recentQ)->fetchAll();

// SA-only: pending signups count
$pendingSignups = 0;
if ($isSA) {
    $pendingSignups = $db->query("SELECT COUNT(*) FROM signups WHERE status='pending'")->fetchColumn();
}

$pageTitle = 'Dashboard';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="mb-1 fw-bold">
      Welcome back, <?= e($user['first_name']) ?>!
    </h4>
    <p class="text-muted mb-0 small">Here's your truck tracking overview for today.</p>
  </div>
  <?php if (hasPermission('shipments','can_add')): ?>
  <a href="<?= BASE_PATH ?>/shipment_form.php" class="btn btn-primary">
    <i class="bi bi-plus-lg me-1"></i>New Shipment
  </a>
  <?php endif; ?>
</div>

<!-- ── Stat cards ─────────────────────────────────────────── -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-primary-subtle text-primary rounded-circle">
          <i class="bi bi-truck"></i>
        </div>
        <div>
          <div class="stat-number"><?= number_format((int)$activeCount) ?></div>
          <div class="stat-label">Active Shipments</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-success-subtle text-success rounded-circle">
          <i class="bi bi-check-circle"></i>
        </div>
        <div>
          <div class="stat-number"><?= number_format((int)$monthCount) ?></div>
          <div class="stat-label">Completed This Month</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-purple-subtle text-purple rounded-circle">
          <i class="bi bi-currency-dollar"></i>
        </div>
        <div>
          <div class="stat-number"><?= formatMoney($monthRevenue) ?></div>
          <div class="stat-label">Revenue This Month</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-warning-subtle text-warning rounded-circle">
          <i class="bi bi-receipt"></i>
        </div>
        <div>
          <div class="stat-number"><?= number_format((int)$pendingInvoices) ?></div>
          <div class="stat-label">Pending Invoices</div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if ($isSA && $pendingSignups > 0): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
  <i class="bi bi-bell-fill fs-5"></i>
  <div>
    <strong><?= $pendingSignups ?> pending signup<?= $pendingSignups > 1 ? 's' : '' ?></strong> awaiting review.
    <a href="<?= BASE_PATH ?>/superadmin/signups.php" class="alert-link ms-2">Review now →</a>
  </div>
</div>
<?php endif; ?>

<!-- ── Charts row ─────────────────────────────────────────── -->
<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white border-0 fw-semibold">
        <i class="bi bi-bar-chart me-2 text-primary"></i>Shipments &amp; Revenue (Last 6 Months)
      </div>
      <div class="card-body">
        <canvas id="monthlyChart" height="110"></canvas>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white border-0 fw-semibold">
        <i class="bi bi-pie-chart me-2 text-primary"></i>Status Distribution
      </div>
      <div class="card-body d-flex align-items-center justify-content-center">
        <canvas id="statusChart" style="max-height:200px"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- ── Bottom row ─────────────────────────────────────────── -->
<div class="row g-3">
  <!-- Recent Activity -->
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white border-0 fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clock-history me-2 text-primary"></i>Recent Activity</span>
        <a href="<?= BASE_PATH ?>/shipments.php" class="btn btn-sm btn-outline-primary">View All</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover mb-0 align-middle small">
            <thead class="table-light">
              <tr>
                <th>#</th>
                <?php if ($isSA): ?><th>Company</th><?php endif; ?>
                <th>Summary</th>
                <th>Status</th>
                <th>Updated</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($recentShipments): ?>
                <?php foreach ($recentShipments as $s): ?>
                <tr>
                  <td><a href="<?= BASE_PATH ?>/shipment_view.php?id=<?= $s['id'] ?>" class="fw-semibold">#<?= $s['id'] ?></a></td>
                  <?php if ($isSA): ?><td><?= e($s['company_name'] ?? '') ?></td><?php endif; ?>
                  <td><?= e($s['summary'] ?: '(no summary)') ?></td>
                  <td><?= statusBadge($s['status']) ?></td>
                  <td class="text-muted"><?= formatDate($s['updated_at']) ?></td>
                </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="5" class="text-center text-muted py-3">No shipments yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Quick Actions + Stats -->
  <div class="col-lg-4">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header bg-white border-0 fw-semibold">
        <i class="bi bi-lightning me-2 text-primary"></i>Quick Actions
      </div>
      <div class="card-body py-2">
        <?php if (hasPermission('shipments','can_add')): ?>
        <a href="<?= BASE_PATH ?>/shipment_form.php" class="btn btn-outline-primary w-100 text-start mb-2">
          <i class="bi bi-plus-circle me-2"></i>Create New Shipment
        </a>
        <?php endif; ?>
        <?php if (hasPermission('reports','can_view')): ?>
        <a href="<?= BASE_PATH ?>/reports.php" class="btn btn-outline-success w-100 text-start mb-2">
          <i class="bi bi-file-earmark-bar-graph me-2"></i>Generate Report
        </a>
        <?php endif; ?>
        <a href="<?= BASE_PATH ?>/shipments.php?status=Invoice+Sent" class="btn btn-outline-warning w-100 text-start mb-2">
          <i class="bi bi-receipt me-2"></i>View Pending Invoices
        </a>
        <?php if (isAdmin()): ?>
        <a href="<?= BASE_PATH ?>/users.php" class="btn btn-outline-secondary w-100 text-start">
          <i class="bi bi-people me-2"></i>Manage Users
        </a>
        <?php endif; ?>
      </div>
    </div>
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white border-0 fw-semibold">
        <i class="bi bi-graph-up me-2 text-success"></i>Month Summary
      </div>
      <div class="card-body">
        <div class="d-flex justify-content-between border-bottom py-2">
          <span class="text-muted">Total Miles</span>
          <strong>
            <?php
            $miles = $db->query("SELECT COALESCE(SUM(total_miles),0) FROM shipments s $where " .
                ($where ? "AND" : "WHERE") .
                " MONTH(s.created_at)=MONTH(NOW()) AND YEAR(s.created_at)=YEAR(NOW())")->fetchColumn();
            echo number_format((float)$miles);
            ?>
          </strong>
        </div>
        <div class="d-flex justify-content-between border-bottom py-2">
          <span class="text-muted">Detention Charges</span>
          <strong><?= formatMoney($detentionMonth) ?></strong>
        </div>
        <div class="d-flex justify-content-between py-2">
          <span class="text-muted">Total Revenue</span>
          <strong class="text-success"><?= formatMoney($monthRevenue) ?></strong>
        </div>
      </div>
    </div>
  </div>
</div>

<?php
// Pass chart data to JS
$chartLabels  = array_column($monthlyData, 'label');
$chartCounts  = array_column($monthlyData, 'cnt');
$chartRevenue = array_column($monthlyData, 'revenue');
$pieLabels    = array_column($statusData, 'status');
$pieCounts    = array_column($statusData, 'cnt');

$extraJs = '
const monthlyCtx = document.getElementById("monthlyChart").getContext("2d");
new Chart(monthlyCtx, {
  data: {
    labels: ' . json_encode($chartLabels) . ',
    datasets: [
      { type:"bar",  label:"Shipments", data:' . json_encode($chartCounts) . ', backgroundColor:"rgba(13,110,253,.7)", yAxisID:"y" },
      { type:"line", label:"Revenue($)", data:' . json_encode($chartRevenue) . ', borderColor:"#198754", tension:.4, yAxisID:"y1", fill:false }
    ]
  },
  options: {
    responsive:true, interaction:{mode:"index",intersect:false},
    scales:{
      y:  {type:"linear",position:"left",  title:{display:true,text:"Shipments"}},
      y1: {type:"linear",position:"right", grid:{drawOnChartArea:false}, title:{display:true,text:"Revenue"}}
    }
  }
});

const pieCtx = document.getElementById("statusChart").getContext("2d");
new Chart(pieCtx, {
  type:"doughnut",
  data:{
    labels:' . json_encode($pieLabels) . ',
    datasets:[{data:' . json_encode($pieCounts) . ',
      backgroundColor:["#0d6efd","#198754","#ffc107","#dc3545","#6c757d","#0dcaf0","#fd7e14","#6610f2","#20c997","#d63384","#adb5bd","#495057","#0a58ca","#146c43","#84010a","#664d03"]
    }]
  },
  options:{responsive:true,plugins:{legend:{position:"bottom",labels:{boxWidth:12,font:{size:11}}}}}
});
';
include __DIR__ . '/includes/footer.php';
?>
