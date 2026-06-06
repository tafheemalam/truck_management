<?php
require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();
requireSuperAdmin();

$db = getDB();

// ── Handle actions ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $action = $_POST['action'] ?? '';
    $cid    = (int)($_POST['company_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');

    if ($cid) {
        switch ($action) {
            case 'activate':
                $db->prepare("UPDATE companies SET status='active', approved_by=?, approved_at=NOW(), suspension_reason=NULL WHERE id=?")
                   ->execute([currentUserId(), $cid]);
                setFlash('success', 'Company activated.');
                break;

            case 'trial':
                $db->prepare("UPDATE companies SET status='trial', trial_start=NOW(), trial_end=DATE_ADD(NOW(),INTERVAL ? DAY), approved_by=?, approved_at=NOW() WHERE id=?")
                   ->execute([TRIAL_DAYS, currentUserId(), $cid]);
                setFlash('success', 'Company set to ' . TRIAL_DAYS . '-day trial.');
                break;

            case 'inactivate':
                if (!$reason) {
                    setFlash('error', 'A reason is required to inactivate a company.');
                    break;
                }
                $db->prepare("UPDATE companies SET status='suspended', terminated_by=?, terminated_at=NOW(), suspension_reason=? WHERE id=?")
                   ->execute([currentUserId(), $reason, $cid]);
                logActivity(currentUserId(), null, 'company_inactivate', 'company', $cid, $reason);
                setFlash('warning', 'Company inactivated.');
                break;

            case 'cancel':
                $db->prepare("UPDATE companies SET status='cancelled', terminated_by=?, terminated_at=NOW(), suspension_reason=? WHERE id=?")
                   ->execute([currentUserId(), $reason ?: 'Cancelled by super admin.', $cid]);
                logActivity(currentUserId(), null, 'company_cancel', 'company', $cid, $reason);
                setFlash('warning', 'Company account cancelled.');
                break;
        }
    }
    redirect(BASE_PATH . '/superadmin/companies.php');
}

// ── Load companies ────────────────────────────────────────────
$companies = $db->query("
    SELECT c.*,
           (SELECT COUNT(*) FROM users    WHERE company_id = c.id) AS user_count,
           (SELECT COUNT(*) FROM shipments WHERE company_id = c.id) AS shipment_count,
           pt.name AS tier_name,
           u.first_name AS approved_fname, u.last_name AS approved_lname,
           t.first_name AS terminated_fname, t.last_name AS terminated_lname
    FROM companies c
    LEFT JOIN pricing_tiers pt ON c.pricing_tier_id = pt.id
    LEFT JOIN users u ON c.approved_by  = u.id
    LEFT JOIN users t ON c.terminated_by = u.id
    ORDER BY FIELD(c.status,'pending','trial','active','suspended','cancelled'), c.name
")->fetchAll();

$pageTitle = 'Companies';
include dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0"><i class="bi bi-building-fill me-2 text-primary"></i>Companies</h4>
  <a href="company_form.php" class="btn btn-primary btn-sm">
    <i class="bi bi-plus-lg me-1"></i>Add Company
  </a>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small" id="companiesTable">
        <thead class="table-dark">
          <tr>
            <th>Company</th><th>Email</th><th>Status</th>
            <th>Tier</th><th>Trial Ends</th><th>Users</th>
            <th>Suspension Reason</th><th>Since</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($companies as $co):
            $sc = match($co['status']){ 'active'=>'success','trial'=>'warning','pending'=>'secondary','suspended'=>'danger','cancelled'=>'dark',default=>'secondary' };
          ?>
          <tr>
            <td class="fw-semibold"><?= e($co['name']) ?></td>
            <td><?= e($co['email']) ?></td>
            <td><span class="badge text-bg-<?= $sc ?>"><?= ucfirst(e($co['status'])) ?></span></td>
            <td><?= e($co['tier_name'] ?: '—') ?></td>
            <td>
              <?php if ($co['trial_end']): ?>
                <?php $dl = (int)((strtotime($co['trial_end']) - time()) / 86400); ?>
                <span class="<?= $dl < 3 ? 'text-danger fw-bold' : '' ?>">
                  <?= formatDate($co['trial_end']) ?>
                  <small class="text-muted">(<?= $dl >= 0 ? $dl.'d' : 'expired' ?>)</small>
                </span>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td><?= $co['user_count'] ?></td>
            <td>
              <?php if ($co['suspension_reason']): ?>
                <span class="text-danger small" title="<?= e($co['suspension_reason']) ?>">
                  <?= e(mb_strimwidth($co['suspension_reason'], 0, 40, '…')) ?>
                </span>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td><?= formatDate($co['created_at']) ?></td>
            <td>
              <div class="d-flex gap-1 flex-wrap">
                <a href="company_form.php?id=<?= $co['id'] ?>" class="btn btn-xs btn-outline-secondary" title="Edit">
                  <i class="bi bi-pencil"></i>
                </a>

                <?php if (in_array($co['status'], ['trial','active'])): ?>
                <!-- Inactivate button → triggers modal -->
                <button class="btn btn-xs btn-outline-danger btn-inactivate"
                        data-id="<?= $co['id'] ?>"
                        data-name="<?= e($co['name']) ?>"
                        title="Inactivate">
                  <i class="bi bi-slash-circle"></i> Inactivate
                </button>
                <?php endif; ?>

                <?php if (in_array($co['status'], ['pending','suspended','cancelled'])): ?>
                <div class="dropdown">
                  <button class="btn btn-xs btn-outline-success dropdown-toggle" data-bs-toggle="dropdown">
                    Restore
                  </button>
                  <ul class="dropdown-menu">
                    <li>
                      <form method="post">
                        <?= csrfField() ?><input type="hidden" name="action" value="trial"><input type="hidden" name="company_id" value="<?= $co['id'] ?>">
                        <button class="dropdown-item"><i class="bi bi-hourglass me-2 text-warning"></i>Set Trial</button>
                      </form>
                    </li>
                    <li>
                      <form method="post">
                        <?= csrfField() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="company_id" value="<?= $co['id'] ?>">
                        <button class="dropdown-item"><i class="bi bi-check-circle me-2 text-success"></i>Activate</button>
                      </form>
                    </li>
                  </ul>
                </div>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ── Inactivate Modal (requires reason) ─────────────────── -->
<div class="modal fade" id="inactivateModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post" id="inactivateForm">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="inactivate">
        <input type="hidden" name="company_id" id="inactivateId">
        <div class="modal-header bg-danger text-white">
          <h5 class="modal-title"><i class="bi bi-slash-circle me-2"></i>Inactivate Company</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-warning small mb-3">
            <i class="bi bi-exclamation-triangle me-1"></i>
            Inactivating <strong id="inactivateName"></strong> will block all its users from logging in immediately.
          </div>
          <label class="form-label fw-semibold">Reason / Comments <span class="text-danger">*</span></label>
          <textarea name="reason" id="inactivateReason" class="form-control" rows="4"
                    placeholder="Enter the reason for inactivating this company account…"
                    required minlength="10"></textarea>
          <div class="form-text">Minimum 10 characters. This will be recorded and visible in the company list.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">
            <i class="bi bi-slash-circle me-2"></i>Inactivate Company
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraJs = '
$("#companiesTable").DataTable({ pageLength:25, order:[] });

$(".btn-inactivate").on("click", function() {
  const id   = $(this).data("id");
  const name = $(this).data("name");
  $("#inactivateId").val(id);
  $("#inactivateName").text(name);
  $("#inactivateReason").val("");
  new bootstrap.Modal(document.getElementById("inactivateModal")).show();
});

$("#inactivateForm").on("submit", function(e) {
  const reason = $("#inactivateReason").val().trim();
  if (reason.length < 10) {
    e.preventDefault();
    $("#inactivateReason").addClass("is-invalid");
    return;
  }
  $("#inactivateReason").removeClass("is-invalid");
});
';
include dirname(__DIR__) . '/includes/footer.php';
?>
