<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requireAdmin();

$id     = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;

if ($isEdit) guard('users','can_edit');
else         guard('users','can_add');

$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();
$user      = [];

if ($isEdit) {
    $q = $db->prepare("SELECT * FROM users WHERE id=?" . (!$isSA ? " AND company_id=$companyId" : ""));
    $q->execute([$id]);
    $user = $q->fetch();
    if (!$user) { setFlash('error','User not found.'); redirect(BASE_PATH.'/users.php'); }
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $f = [
        'first_name' => trim($_POST['first_name'] ?? ''),
        'last_name'  => trim($_POST['last_name']  ?? ''),
        'email'      => trim($_POST['email']       ?? ''),
        'phone'      => trim($_POST['phone']       ?? ''),
        'role_id'    => (int)($_POST['role_id']    ?? 0),
        'status'     => trim($_POST['status']      ?? 'active'),
        'password'   => trim($_POST['password']    ?? ''),
        'confirm'    => trim($_POST['confirm']      ?? ''),
    ];

    if (!$f['first_name']) $errors[] = 'First name required.';
    if (!$f['last_name'])  $errors[] = 'Last name required.';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email required.';
    if (!$f['role_id'])    $errors[] = 'Role required.';
    if (!$isEdit && strlen($f['password']) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($f['password'] && $f['password'] !== $f['confirm']) $errors[] = 'Passwords do not match.';

    // Duplicate email check
    $dup = $db->prepare("SELECT id FROM users WHERE email=?" . ($isEdit ? " AND id!=?" : ""));
    $dup->execute($isEdit ? [$f['email'], $id] : [$f['email']]);
    if ($dup->fetch()) $errors[] = 'Email already in use.';

    // Role level guard: admin can't create super-admins
    $roleLevel = (int)$db->query("SELECT level FROM roles WHERE id={$f['role_id']}")->fetchColumn();
    if (!$isSA && $roleLevel < 2) $errors[] = 'You cannot assign that role.';

    // Determine company
    if ($isSA) {
        $cid = (int)($_POST['company_id'] ?? 0) ?: null;
    } else {
        $cid = $companyId;
    }

    if (!$errors) {
        if ($isEdit) {
            $params = [$f['first_name'], $f['last_name'], $f['email'], $f['phone'] ?: null,
                       $f['role_id'], $f['status'], $id];
            if ($isSA) {
                array_splice($params, 6, 0, [$cid]);
                $db->prepare("UPDATE users SET first_name=?,last_name=?,email=?,phone=?,role_id=?,status=?,company_id=? WHERE id=?")->execute($params);
            } else {
                $db->prepare("UPDATE users SET first_name=?,last_name=?,email=?,phone=?,role_id=?,status=? WHERE id=?")->execute($params);
            }
            if ($f['password']) {
                $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($f['password'], PASSWORD_DEFAULT), $id]);
            }
            setFlash('success', 'User updated.');
        } else {
            $hash = password_hash($f['password'], PASSWORD_DEFAULT);
            $db->prepare("INSERT INTO users (company_id,role_id,first_name,last_name,email,password,phone,status,created_by)
                          VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$cid, $f['role_id'], $f['first_name'], $f['last_name'],
                          $f['email'], $hash, $f['phone'] ?: null, $f['status'], currentUserId()]);
            setFlash('success', 'User created. They can now log in.');
        }
        logActivity(currentUserId(), $companyId, ($isEdit ? 'edit' : 'create') . '_user', 'user', $isEdit ? $id : 0);
        redirect(BASE_PATH . '/users.php');
    }
}

// Roles available to current user
$minLevel = $isSA ? 1 : 2;
$roles = $db->query("SELECT * FROM roles WHERE (company_id IS NULL OR company_id=" . (int)($isSA ? 0 : $companyId) . ") AND level >= $minLevel ORDER BY level")->fetchAll();
if (!$isSA) {
    $companyRoles = $db->prepare("SELECT * FROM roles WHERE company_id=? ORDER BY level");
    $companyRoles->execute([$companyId]);
    $roles = array_merge($roles, $companyRoles->fetchAll());
}

$companies = $isSA ? $db->query("SELECT id,name FROM companies WHERE status IN ('active','trial') ORDER BY name")->fetchAll() : [];

$pageTitle = $isEdit ? 'Edit User' : 'Add User';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex align-items-center gap-3 mb-4">
  <a href="<?= BASE_PATH ?>/users.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
  <h4 class="fw-bold mb-0"><?= $isEdit ? 'Edit User' : 'Add User' ?></h4>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger">
  <ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>

<div class="row justify-content-center">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm">
      <div class="card-body p-4">
        <form method="post" novalidate>
          <?= csrfField() ?>
          <div class="row g-3">
            <?php if ($isSA): ?>
            <div class="col-12">
              <label class="form-label fw-semibold">Company</label>
              <select name="company_id" class="form-select">
                <option value="">— Super Admin (no company) —</option>
                <?php foreach ($companies as $c): ?>
                  <option value="<?= $c['id'] ?>" <?= ($user['company_id'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php endif; ?>

            <div class="col-md-6">
              <label class="form-label fw-semibold">First Name *</label>
              <input type="text" name="first_name" class="form-control" required
                     value="<?= e($user['first_name'] ?? $_POST['first_name'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Last Name *</label>
              <input type="text" name="last_name" class="form-control" required
                     value="<?= e($user['last_name'] ?? $_POST['last_name'] ?? '') ?>">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Email *</label>
              <input type="email" name="email" class="form-control" required
                     value="<?= e($user['email'] ?? $_POST['email'] ?? '') ?>">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Phone</label>
              <input type="tel" name="phone" class="form-control"
                     value="<?= e($user['phone'] ?? $_POST['phone'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Role *</label>
              <select name="role_id" class="form-select" required>
                <option value="">Select Role</option>
                <?php foreach ($roles as $r): ?>
                  <option value="<?= $r['id'] ?>" <?= ($user['role_id'] ?? '') == $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Status</label>
              <select name="status" class="form-select">
                <?php foreach (['active','inactive','suspended'] as $st): ?>
                  <option value="<?= $st ?>" <?= ($user['status'] ?? 'active') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12"><hr class="my-1"></div>
            <div class="col-md-6">
              <label class="form-label fw-semibold"><?= $isEdit ? 'New Password' : 'Password *' ?></label>
              <input type="password" name="password" class="form-control"
                     placeholder="<?= $isEdit ? 'Leave blank to keep' : 'Min 8 characters' ?>"
                     <?= !$isEdit ? 'required' : '' ?>>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Confirm Password</label>
              <input type="password" name="confirm" class="form-control">
            </div>
          </div>

          <div class="d-grid gap-2 mt-4">
            <button type="submit" class="btn btn-primary fw-semibold">
              <i class="bi bi-<?= $isEdit ? 'save' : 'person-plus' ?> me-2"></i>
              <?= $isEdit ? 'Save Changes' : 'Create User' ?>
            </button>
            <a href="<?= BASE_PATH ?>/users.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
