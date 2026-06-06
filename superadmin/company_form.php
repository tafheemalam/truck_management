<?php
require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();
requireSuperAdmin();

$db     = getDB();
$id     = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;
$co     = [];

if ($isEdit) {
    $co = $db->query("SELECT * FROM companies WHERE id=$id")->fetch();
    if (!$co) { setFlash('error','Company not found.'); redirect(BASE_PATH.'/superadmin/companies.php'); }
}

$errors = [];
$tiers  = $db->query("SELECT id,name FROM pricing_tiers WHERE status='active' ORDER BY price_monthly")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $f = [
        'name'            => trim($_POST['name']   ?? ''),
        'email'           => trim($_POST['email']  ?? ''),
        'phone'           => trim($_POST['phone']  ?? ''),
        'address'         => trim($_POST['address'] ?? ''),
        'status'          => trim($_POST['status'] ?? 'pending'),
        'pricing_tier_id' => (int)($_POST['pricing_tier_id'] ?? 0) ?: null,
        'notes'           => trim($_POST['notes']  ?? ''),
    ];

    if (!$f['name'])  $errors[] = 'Company name required.';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email required.';

    if (!$errors) {
        $params = [$f['name'],$f['email'],$f['phone']?:null,$f['address']?:null,$f['status'],$f['pricing_tier_id'],$f['notes']?:null];
        if ($isEdit) {
            $params[] = $id;
            $db->prepare("UPDATE companies SET name=?,email=?,phone=?,address=?,status=?,pricing_tier_id=?,notes=? WHERE id=?")->execute($params);
            // Handle trial activation
            if ($_POST['set_trial'] ?? '') {
                $db->prepare("UPDATE companies SET status='trial', trial_start=NOW(), trial_end=DATE_ADD(NOW(),INTERVAL ? DAY), approved_by=?, approved_at=NOW() WHERE id=?")
                   ->execute([TRIAL_DAYS, currentUserId(), $id]);
            }
        } else {
            $db->prepare("INSERT INTO companies (name,email,phone,address,status,pricing_tier_id,notes) VALUES(?,?,?,?,?,?,?)")->execute($params);
            $newId = $db->lastInsertId();
            if ($_POST['set_trial'] ?? '') {
                $db->prepare("UPDATE companies SET status='trial', trial_start=NOW(), trial_end=DATE_ADD(NOW(),INTERVAL ? DAY), approved_by=?, approved_at=NOW() WHERE id=?")
                   ->execute([TRIAL_DAYS, currentUserId(), $newId]);
            }
        }
        setFlash('success', $isEdit ? 'Company updated.' : 'Company created.');
        redirect(BASE_PATH . '/superadmin/companies.php');
    }
}

$pageTitle = $isEdit ? 'Edit Company' : 'Add Company';
include dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex align-items-center gap-3 mb-4">
  <a href="companies.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
  <h4 class="fw-bold mb-0"><?= $isEdit ? 'Edit: ' . e($co['name']) : 'Add Company' ?></h4>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= e($e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm">
      <div class="card-body p-4">
        <form method="post" novalidate>
          <?= csrfField() ?>
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Company Name *</label>
              <input type="text" name="name" class="form-control" required value="<?= e($co['name'] ?? $_POST['name'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Email *</label>
              <input type="email" name="email" class="form-control" required value="<?= e($co['email'] ?? $_POST['email'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Phone</label>
              <input type="tel" name="phone" class="form-control" value="<?= e($co['phone'] ?? '') ?>">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Address</label>
              <input type="text" name="address" class="form-control" value="<?= e($co['address'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Status</label>
              <select name="status" class="form-select">
                <?php foreach (['pending','trial','active','suspended','cancelled'] as $st): ?>
                  <option value="<?= $st ?>" <?= ($co['status'] ?? 'pending') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Pricing Tier</label>
              <select name="pricing_tier_id" class="form-select">
                <option value="">None</option>
                <?php foreach ($tiers as $t): ?>
                  <option value="<?= $t['id'] ?>" <?= ($co['pricing_tier_id'] ?? '') == $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="notes" class="form-control" rows="2"><?= e($co['notes'] ?? '') ?></textarea>
            </div>
            <div class="col-12">
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="set_trial" id="setTrial" value="1"
                       <?= ($co['status'] ?? '') !== 'active' ? '' : 'disabled' ?>>
                <label class="form-check-label" for="setTrial">
                  Grant <strong><?= TRIAL_DAYS ?>-day trial</strong> immediately (sets status to Trial)
                </label>
              </div>
            </div>
            <?php if ($isEdit && $co['trial_end']): ?>
            <div class="col-12">
              <div class="alert alert-info mb-0 small">
                <i class="bi bi-info-circle me-1"></i>
                Current trial: <?= formatDate($co['trial_start']) ?> → <?= formatDate($co['trial_end']) ?>
              </div>
            </div>
            <?php endif; ?>
          </div>
          <div class="d-grid gap-2 mt-4">
            <button type="submit" class="btn btn-primary fw-semibold">
              <i class="bi bi-save me-2"></i><?= $isEdit ? 'Save Changes' : 'Create Company' ?>
            </button>
            <a href="companies.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
