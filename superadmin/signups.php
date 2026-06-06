<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/email.php';
requireLogin();
requireSuperAdmin();

$db = getDB();

// ── Mark all as seen on page visit ───────────────────────────
$db->exec("UPDATE signups SET is_seen = 1");

// ── Handle review actions ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $action = $_POST['action']       ?? '';
    $sid    = (int)($_POST['signup_id'] ?? 0);
    $note   = trim($_POST['review_notes'] ?? '');

    if ($sid) {
        $signup = $db->query("SELECT * FROM signups WHERE id=$sid")->fetch();
        if ($signup) {
            $nameParts = explode(' ', $signup['contact_name'], 2);
            $tmpPwd    = ucfirst(strtok($signup['email'], '@')) . '123!';
            $hash      = password_hash($tmpPwd, PASSWORD_DEFAULT);

            switch ($action) {
                case 'approve_trial':
                    $db->prepare("UPDATE signups SET status='approved_trial', reviewed_by=?, reviewed_at=NOW(), review_notes=?, is_seen=1 WHERE id=?")
                       ->execute([currentUserId(), $note ?: null, $sid]);

                    $db->prepare("INSERT INTO companies (name,email,phone,status,trial_start,trial_end,approved_by,approved_at,pricing_tier_id) VALUES(?,?,?,'trial',NOW(),DATE_ADD(NOW(),INTERVAL ? DAY),?,NOW(),?)")
                       ->execute([$signup['company_name'], $signup['email'], $signup['phone'] ?: null,
                                  TRIAL_DAYS, currentUserId(), $signup['selected_plan_id'] ?: null]);
                    $compId = (int)$db->lastInsertId();

                    $db->prepare("INSERT INTO users (company_id,role_id,first_name,last_name,email,password,status,created_by) VALUES(?,2,?,?,?,?,'active',?)")
                       ->execute([$compId, $nameParts[0], $nameParts[1] ?? '', $signup['email'], $hash, currentUserId()]);

                    // Send approval email
                    $trialEnd = date('F j, Y', strtotime('+' . TRIAL_DAYS . ' days'));
                    $emailSent = sendEmail(
                        $signup['email'], $signup['contact_name'],
                        APP_NAME . ' – Your Trial Account is Ready!',
                        emailApprovalTrial($signup, $tmpPwd, $trialEnd)
                    );
                    $db->prepare("UPDATE signups SET email_sent_at=NOW() WHERE id=?")->execute([$sid]);

                    logActivity(currentUserId(), null, 'signup_approve_trial', 'signup', $sid);
                    setFlash('success',
                        "Trial approved! Temp password: <strong>$tmpPwd</strong>" .
                        ($emailSent ? ' · Approval email sent.' : ' · Email could not be sent — share password manually.')
                    );
                    break;

                case 'approve_active':
                    $db->prepare("UPDATE signups SET status='approved_active', reviewed_by=?, reviewed_at=NOW(), review_notes=?, is_seen=1 WHERE id=?")
                       ->execute([currentUserId(), $note ?: null, $sid]);

                    $db->prepare("INSERT INTO companies (name,email,phone,status,approved_by,approved_at,pricing_tier_id) VALUES(?,?,?,'active',?,NOW(),?)")
                       ->execute([$signup['company_name'], $signup['email'], $signup['phone'] ?: null,
                                  currentUserId(), $signup['selected_plan_id'] ?: null]);
                    $compId = (int)$db->lastInsertId();

                    $db->prepare("INSERT INTO users (company_id,role_id,first_name,last_name,email,password,status,created_by) VALUES(?,2,?,?,?,?,'active',?)")
                       ->execute([$compId, $nameParts[0], $nameParts[1] ?? '', $signup['email'], $hash, currentUserId()]);

                    // Send approval email
                    $emailSent = sendEmail(
                        $signup['email'], $signup['contact_name'],
                        APP_NAME . ' – Your Account is Active!',
                        emailApprovalActive($signup, $tmpPwd)
                    );
                    $db->prepare("UPDATE signups SET email_sent_at=NOW() WHERE id=?")->execute([$sid]);

                    logActivity(currentUserId(), null, 'signup_approve_active', 'signup', $sid);
                    setFlash('success',
                        "Approved as Active! Temp password: <strong>$tmpPwd</strong>" .
                        ($emailSent ? ' · Email sent.' : ' · Email could not be sent — share password manually.')
                    );
                    break;

                case 'reject':
                    $db->prepare("UPDATE signups SET status='rejected', reviewed_by=?, reviewed_at=NOW(), review_notes=?, is_seen=1 WHERE id=?")
                       ->execute([currentUserId(), $note ?: null, $sid]);

                    // Send rejection email
                    $emailSent = sendEmail(
                        $signup['email'], $signup['contact_name'],
                        APP_NAME . ' – Application Status Update',
                        emailRejection($signup, $note)
                    );
                    $db->prepare("UPDATE signups SET email_sent_at=NOW() WHERE id=?")->execute([$sid]);

                    logActivity(currentUserId(), null, 'signup_reject', 'signup', $sid);
                    setFlash('warning',
                        'Signup rejected.' .
                        ($emailSent ? ' Rejection email sent to ' . $signup['email'] . '.' : ' Email could not be sent.')
                    );
                    break;
            }
        }
    }
    redirect(BASE_PATH . '/superadmin/signups.php');
}

// ── Load signups with plan info ───────────────────────────────
$filter = trim($_GET['filter'] ?? 'all');
$whereSQL = match($filter) {
    'pending'  => "WHERE s.status='pending'",
    'approved' => "WHERE s.status IN ('approved_trial','approved_active')",
    'rejected' => "WHERE s.status='rejected'",
    'paid'     => "WHERE s.payment_type='paid'",
    default    => ''
};

$signups = $db->query("
    SELECT s.*, pt.name AS plan_name, pt.price_monthly,
           u.first_name AS reviewer_fname, u.last_name AS reviewer_lname
    FROM signups s
    LEFT JOIN pricing_tiers pt ON s.selected_plan_id = pt.id
    LEFT JOIN users u ON s.reviewed_by = u.id
    $whereSQL
    ORDER BY FIELD(s.status,'pending','approved_trial','approved_active','rejected'),
             s.payment_type DESC, s.created_at DESC
")->fetchAll();

$counts = $db->query("
    SELECT
      COUNT(*)                             AS total,
      SUM(status='pending')                AS pending,
      SUM(status IN ('approved_trial','approved_active')) AS approved,
      SUM(status='rejected')               AS rejected,
      SUM(payment_type='paid')             AS paid
    FROM signups
")->fetch();

$pageTitle = 'Subscription Requests';
include dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h4 class="fw-bold mb-0">
    <i class="bi bi-bell-fill me-2 text-primary"></i>Subscription Requests
  </h4>
  <?php if (MAIL_DRIVER === 'log'): ?>
  <div class="alert alert-info py-1 px-3 mb-0 small">
    <i class="bi bi-info-circle me-1"></i>
    Email driver is set to <strong>log</strong> — emails are saved to
    <code>storage/emails.log</code>.
    Change <code>MAIL_DRIVER</code> in config.php for live sending.
  </div>
  <?php endif; ?>
</div>

<!-- Filter tabs -->
<ul class="nav nav-pills mb-3 gap-1 flex-wrap">
  <?php
  $tabs = [
    'all'      => ['All',        $counts['total'],    'secondary'],
    'pending'  => ['Pending',    $counts['pending'],  'warning'],
    'approved' => ['Approved',   $counts['approved'], 'success'],
    'rejected' => ['Rejected',   $counts['rejected'], 'danger'],
    'paid'     => ['Paid',       $counts['paid'],     'primary'],
  ];
  foreach ($tabs as $key => [$label, $count, $color]):
    $active = $filter === $key ? 'active' : '';
  ?>
  <li class="nav-item">
    <a class="nav-link <?= $active ?>" href="?filter=<?= $key ?>">
      <?= $label ?>
      <span class="badge text-bg-<?= $active ? 'light text-dark' : $color ?> ms-1"><?= $count ?></span>
    </a>
  </li>
  <?php endforeach; ?>
</ul>

<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small" id="signupsTable">
        <thead class="table-dark">
          <tr>
            <th>Company</th><th>Contact</th><th>Email</th>
            <th>Plan</th><th>Payment</th><th>Status</th>
            <th>Email Sent</th><th>Submitted</th>
            <th>Notes</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($signups as $su):
            $sc = match($su['status']){'pending'=>'warning','approved_trial'=>'success','approved_active'=>'primary','rejected'=>'danger',default=>'secondary'};
          ?>
          <tr class="<?= $su['status']==='pending' ? 'table-warning' : '' ?>">
            <td class="fw-semibold">
              <?= e($su['company_name']) ?>
              <?php if (!$su['is_seen'] && $su['status']==='pending'): ?>
                <span class="badge text-bg-danger ms-1" style="font-size:.6rem">NEW</span>
              <?php endif; ?>
            </td>
            <td><?= e($su['contact_name']) ?></td>
            <td><?= e($su['email']) ?></td>
            <td>
              <?php if ($su['plan_name']): ?>
                <span class="fw-semibold"><?= e($su['plan_name']) ?></span>
                <div class="text-muted"><?= formatMoney($su['price_monthly']) ?>/mo</div>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td>
              <?php if ($su['payment_type'] === 'paid'): ?>
                <span class="badge text-bg-success">
                  <i class="bi bi-credit-card me-1"></i>
                  Paid <?= $su['payment_amount'] ? formatMoney($su['payment_amount']) : '' ?>
                </span>
              <?php else: ?>
                <span class="badge text-bg-secondary">
                  <i class="bi bi-hourglass me-1"></i>Trial
                </span>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge text-bg-<?= $sc ?>">
                <?= e(ucwords(str_replace('_',' ',$su['status']))) ?>
              </span>
            </td>
            <td>
              <?php if ($su['email_sent_at']): ?>
                <span class="text-success"><i class="bi bi-envelope-check me-1"></i><?= formatDate($su['email_sent_at']) ?></span>
              <?php else: ?>
                <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td><?= formatDate($su['created_at']) ?></td>
            <td class="text-truncate" style="max-width:110px" title="<?= e($su['review_notes']) ?>">
              <?= e($su['review_notes'] ?: '—') ?>
            </td>
            <td>
              <?php if ($su['status'] === 'pending'): ?>
              <div class="d-flex gap-1">
                <button class="btn btn-xs btn-success btn-review"
                        data-id="<?= $su['id'] ?>" data-action="approve_trial"
                        data-company="<?= e($su['company_name']) ?>"
                        data-paid="<?= $su['payment_type']==='paid' ? 1 : 0 ?>">
                  <i class="bi bi-hourglass me-1"></i>Trial
                </button>
                <button class="btn btn-xs btn-primary btn-review"
                        data-id="<?= $su['id'] ?>" data-action="approve_active"
                        data-company="<?= e($su['company_name']) ?>"
                        data-paid="<?= $su['payment_type']==='paid' ? 1 : 0 ?>">
                  <i class="bi bi-check-circle me-1"></i>Active
                </button>
                <button class="btn btn-xs btn-danger btn-review"
                        data-id="<?= $su['id'] ?>" data-action="reject"
                        data-company="<?= e($su['company_name']) ?>"
                        data-paid="0">
                  <i class="bi bi-x-circle me-1"></i>Reject
                </button>
              </div>
              <?php else: ?>
                <span class="text-muted small">Reviewed</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Review Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post" id="reviewForm">
        <?= csrfField() ?>
        <input type="hidden" name="action"    id="reviewAction">
        <input type="hidden" name="signup_id" id="reviewId">
        <div class="modal-header" id="reviewHeader">
          <h5 class="modal-title" id="reviewTitle">Review Request</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="alert small mb-3" id="reviewInfo"></div>
          <div class="alert alert-primary small py-2 mb-3" id="emailNotice">
            <i class="bi bi-envelope me-1"></i>
            An email will be sent automatically to the applicant.
          </div>
          <label class="form-label fw-semibold">Notes / Comments <span class="text-muted fw-normal">(optional)</span></label>
          <textarea name="review_notes" class="form-control" rows="3"
                    placeholder="Internal notes or message to include in the email…"></textarea>
          <div class="form-text">Notes will be included in the email sent to the applicant.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn" id="reviewSubmit">Confirm</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraJs = '
$("#signupsTable").DataTable({ order:[[7,"desc"]], pageLength:25 });

$(".btn-review").on("click", function() {
  const act     = $(this).data("action");
  const company = $(this).data("company");
  const id      = $(this).data("id");
  const isPaid  = $(this).data("paid") == 1;

  const cfg = {
    approve_trial:  {
      title:"Approve with Trial",
      info: isPaid
        ? "<strong>Note:</strong> This applicant has already paid. Consider approving as Active instead."
        : "A company account will be created with a <strong>' . TRIAL_DAYS . '-day free trial</strong>. An approval email will be sent.",
      color:"success", btnClass:"btn-success"
    },
    approve_active: {
      title:"Approve as Active",
      info:"A company account will be created as <strong>Active</strong>. An approval email will be sent with login credentials.",
      color:"primary", btnClass:"btn-primary"
    },
    reject: {
      title:"Reject Request",
      info:"This request will be <strong>rejected</strong>. A rejection email will be sent to the applicant.",
      color:"danger", btnClass:"btn-danger"
    }
  };
  const c = cfg[act];

  $("#reviewAction").val(act);
  $("#reviewId").val(id);
  $("#reviewTitle").text(c.title + ": " + company);
  $("#reviewHeader").removeClass("bg-success bg-primary bg-danger text-white")
                   .addClass("bg-" + c.color + " text-white");
  $("#reviewInfo").removeClass("alert-success alert-primary alert-danger")
                 .addClass("alert-" + c.color).html(c.info);
  $("#reviewSubmit").removeClass("btn-success btn-primary btn-danger")
                   .addClass(c.btnClass).text(c.title);
  new bootstrap.Modal(document.getElementById("reviewModal")).show();
});
';
include dirname(__DIR__) . '/includes/footer.php';
?>
