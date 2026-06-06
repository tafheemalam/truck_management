<?php
require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();
requireSuperAdmin();

$db = getDB();

// ── Subscription request stats ────────────────────────────────
$pending  = (int)$db->query("SELECT COUNT(*) FROM signups WHERE status='pending'")->fetchColumn();
$approved = (int)$db->query("SELECT COUNT(*) FROM signups WHERE status IN ('approved_trial','approved_active')")->fetchColumn();
$rejected = (int)$db->query("SELECT COUNT(*) FROM signups WHERE status='rejected'")->fetchColumn();
$total    = $pending + $approved + $rejected;

// ── Company stats ─────────────────────────────────────────────
$activeCompanies    = (int)$db->query("SELECT COUNT(*) FROM companies WHERE status='active'")->fetchColumn();
$trialCompanies     = (int)$db->query("SELECT COUNT(*) FROM companies WHERE status='trial'")->fetchColumn();
$suspendedCompanies = (int)$db->query("SELECT COUNT(*) FROM companies WHERE status IN ('suspended','cancelled')")->fetchColumn();

// ── Expiring trial subscriptions (within 7 days) ─────────────
$expiringTrials = $db->query("
    SELECT c.*, pt.name AS tier_name,
           DATEDIFF(c.trial_end, NOW()) AS days_left
    FROM companies c
    LEFT JOIN pricing_tiers pt ON c.pricing_tier_id = pt.id
    WHERE c.status = 'trial'
      AND c.trial_end IS NOT NULL
      AND c.trial_end <= DATE_ADD(NOW(), INTERVAL 7 DAY)
    ORDER BY c.trial_end ASC
")->fetchAll();

// ── Expected Monthly Recurring Revenue ───────────────────────
$mrr = (float)$db->query("
    SELECT COALESCE(SUM(pt.price_monthly), 0)
    FROM companies c
    JOIN pricing_tiers pt ON c.pricing_tier_id = pt.id
    WHERE c.status = 'active'
")->fetchColumn();

// ── Unseen notification count ─────────────────────────────────
$unseenNotifs = (int)$db->query("SELECT COUNT(*) FROM signups WHERE is_seen = 0")->fetchColumn();

// ── Recent subscription requests ─────────────────────────────
$recentRequests = $db->query("
    SELECT s.*, u.first_name AS reviewer_fname, u.last_name AS reviewer_lname
    FROM signups s
    LEFT JOIN users u ON s.reviewed_by = u.id
    ORDER BY s.created_at DESC
    LIMIT 8
")->fetchAll();

// ── Monthly signup trend (last 6 months) ─────────────────────
$trend = $db->query("
    SELECT DATE_FORMAT(created_at,'%b %Y') AS month,
           COUNT(*) AS cnt,
           SUM(status IN ('approved_trial','approved_active')) AS approved_cnt
    FROM signups
    GROUP BY YEAR(created_at), MONTH(created_at)
    ORDER BY YEAR(created_at) DESC, MONTH(created_at) DESC
    LIMIT 6
")->fetchAll();
$trend = array_reverse($trend);

$pageTitle = 'Dashboard';
include dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1">Super Admin Dashboard</h4>
    <p class="text-muted mb-0 small">Subscription & company management overview</p>
  </div>
</div>

<!-- ── Stat cards ─────────────────────────────────────────── -->
<div class="row g-3 mb-4">

  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-warning-subtle text-warning rounded-circle">
          <i class="bi bi-hourglass-split"></i>
        </div>
        <div>
          <div class="stat-number"><?= $pending ?></div>
          <div class="stat-label">Pending Requests</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-success-subtle text-success rounded-circle">
          <i class="bi bi-check-circle-fill"></i>
        </div>
        <div>
          <div class="stat-number"><?= $approved ?></div>
          <div class="stat-label">Total Approved</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-danger-subtle text-danger rounded-circle">
          <i class="bi bi-x-circle-fill"></i>
        </div>
        <div>
          <div class="stat-number"><?= $rejected ?></div>
          <div class="stat-label">Total Rejected</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-primary-subtle text-primary rounded-circle">
          <i class="bi bi-currency-dollar"></i>
        </div>
        <div>
          <div class="stat-number"><?= formatMoney($mrr) ?></div>
          <div class="stat-label">Expected MRR</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-success-subtle text-success rounded-circle">
          <i class="bi bi-building-check"></i>
        </div>
        <div>
          <div class="stat-number"><?= $activeCompanies ?></div>
          <div class="stat-label">Active Companies</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-warning-subtle text-warning rounded-circle">
          <i class="bi bi-hourglass"></i>
        </div>
        <div>
          <div class="stat-number"><?= $trialCompanies ?></div>
          <div class="stat-label">On Trial</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-danger-subtle text-danger rounded-circle">
          <i class="bi bi-building-slash"></i>
        </div>
        <div>
          <div class="stat-number"><?= $suspendedCompanies ?></div>
          <div class="stat-label">Suspended / Cancelled</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="card stat-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="stat-icon bg-info-subtle text-info rounded-circle">
          <i class="bi bi-send-fill"></i>
        </div>
        <div>
          <div class="stat-number"><?= $total ?></div>
          <div class="stat-label">Total Requests</div>
        </div>
      </div>
    </div>
  </div>

</div>

<?php if ($pending > 0): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
  <i class="bi bi-bell-fill fs-5"></i>
  <div>
    <strong><?= $pending ?> subscription request<?= $pending > 1 ? 's' : '' ?></strong> awaiting your review.
    <a href="<?= BASE_PATH ?>/superadmin/signups.php" class="alert-link ms-2">Review now →</a>
  </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">

  <!-- Trend chart -->
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold border-0">
        <i class="bi bi-bar-chart me-2 text-primary"></i>Subscription Requests (Last 6 Months)
      </div>
      <div class="card-body">
        <canvas id="trendChart" height="130"></canvas>
      </div>
    </div>
  </div>

  <!-- Approval rate donut -->
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold border-0">
        <i class="bi bi-pie-chart me-2 text-primary"></i>Request Breakdown
      </div>
      <div class="card-body d-flex flex-column align-items-center justify-content-center">
        <canvas id="breakdownChart" style="max-height:190px"></canvas>
        <div class="row text-center mt-3 w-100">
          <div class="col-4">
            <div class="fw-bold text-warning"><?= $pending ?></div>
            <div class="text-muted" style="font-size:.75rem">Pending</div>
          </div>
          <div class="col-4">
            <div class="fw-bold text-success"><?= $approved ?></div>
            <div class="text-muted" style="font-size:.75rem">Approved</div>
          </div>
          <div class="col-4">
            <div class="fw-bold text-danger"><?= $rejected ?></div>
            <div class="text-muted" style="font-size:.75rem">Rejected</div>
          </div>
        </div>
      </div>
    </div>
  </div>

</div>

<div class="row g-3">

  <!-- Recent subscription requests -->
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white border-0 fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-bell me-2 text-primary"></i>Recent Subscription Requests</span>
        <a href="<?= BASE_PATH ?>/superadmin/signups.php" class="btn btn-sm btn-outline-primary">View All</a>
      </div>
      <div class="card-body p-0">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr><th>Company</th><th>Contact</th><th>Status</th><th>Submitted</th><th></th></tr>
          </thead>
          <tbody>
            <?php if ($recentRequests): ?>
              <?php foreach ($recentRequests as $r):
                $sc = match($r['status']){ 'pending'=>'warning','approved_trial'=>'success','approved_active'=>'primary','rejected'=>'danger',default=>'secondary' };
                $isNew = !$r['is_seen'] && $r['status'] === 'pending';
              ?>
              <tr class="<?= $isNew ? 'table-warning' : '' ?>">
                <td class="fw-semibold">
                  <?= $isNew ? '<span class="badge text-bg-danger me-1" style="font-size:.6rem">NEW</span>' : '' ?>
                  <?= e($r['company_name']) ?>
                </td>
                <td><?= e($r['contact_name']) ?></td>
                <td><span class="badge text-bg-<?= $sc ?>"><?= e(str_replace('_',' ',$r['status'])) ?></span></td>
                <td><?= formatDate($r['created_at']) ?></td>
                <td>
                  <?php if ($r['status'] === 'pending'): ?>
                    <a href="<?= BASE_PATH ?>/superadmin/signups.php" class="btn btn-xs btn-outline-primary">Review</a>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr><td colspan="5" class="text-center text-muted py-3">No requests yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Expiring trials -->
  <div class="col-lg-4">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white border-0 fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-alarm me-2 text-warning"></i>Expiring Trials</span>
        <span class="badge text-bg-warning"><?= count($expiringTrials) ?></span>
      </div>
      <div class="card-body p-0">
        <?php if ($expiringTrials): ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($expiringTrials as $et):
              $dl = (int)$et['days_left'];
              $urgency = $dl <= 0 ? 'danger' : ($dl <= 3 ? 'warning' : 'info');
            ?>
            <li class="list-group-item py-2 px-3 small">
              <div class="d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><?= e($et['name']) ?></span>
                <span class="badge text-bg-<?= $urgency ?>">
                  <?= $dl <= 0 ? 'Expired' : $dl . 'd left' ?>
                </span>
              </div>
              <small class="text-muted"><?= formatDate($et['trial_end']) ?> · <?= e($et['tier_name'] ?: 'No tier') ?></small>
            </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <div class="text-center text-muted py-4 small">
            <i class="bi bi-check-circle text-success fs-4 d-block mb-2"></i>
            No trials expiring within 7 days
          </div>
        <?php endif; ?>
      </div>
      <?php if (count($expiringTrials) > 0): ?>
      <div class="card-footer">
        <a href="<?= BASE_PATH ?>/superadmin/companies.php" class="btn btn-sm btn-outline-warning w-100">
          Manage Companies →
        </a>
      </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<?php
$trendLabels   = array_column($trend, 'month');
$trendCounts   = array_column($trend, 'cnt');
$trendApproved = array_column($trend, 'approved_cnt');

$extraJs = '
const tc = document.getElementById("trendChart").getContext("2d");
new Chart(tc, {
  data: {
    labels: ' . json_encode($trendLabels) . ',
    datasets: [
      { type:"bar",  label:"Total",    data:' . json_encode($trendCounts)   . ', backgroundColor:"rgba(13,110,253,.5)" },
      { type:"bar",  label:"Approved", data:' . json_encode($trendApproved) . ', backgroundColor:"rgba(25,135,84,.7)" }
    ]
  },
  options: { responsive:true, plugins:{ legend:{ position:"bottom" } }, scales:{ y:{ beginAtZero:true, ticks:{ stepSize:1 } } } }
});

const bc = document.getElementById("breakdownChart").getContext("2d");
new Chart(bc, {
  type:"doughnut",
  data:{
    labels:["Pending","Approved","Rejected"],
    datasets:[{ data:[' . $pending . ',' . $approved . ',' . $rejected . '],
      backgroundColor:["#ffc107","#198754","#dc3545"], borderWidth:2 }]
  },
  options:{ responsive:true, plugins:{ legend:{ display:false } }, cutout:"65%" }
});
';
include dirname(__DIR__) . '/includes/footer.php';
?>
