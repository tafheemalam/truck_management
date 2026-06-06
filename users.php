<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
blockSuperAdmin();
requireAdmin();
guard('users', 'can_view');

$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();

// Delete via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    validateCsrf();
    guard('users', 'can_delete');
    $delId = (int)($_POST['user_id'] ?? 0);
    if ($delId && $delId !== currentUserId()) {
        $q = $db->prepare("SELECT id FROM users WHERE id=?" . (!$isSA ? " AND company_id=$companyId" : ""));
        $q->execute([$delId]);
        if ($q->fetch()) {
            $db->prepare("DELETE FROM users WHERE id=?")->execute([$delId]);
            setFlash('success', 'User deleted.');
        }
    }
    redirect(BASE_PATH . '/users.php');
}

$companyFilter = $isSA ? '' : "WHERE u.company_id = $companyId";
$users = $db->query("
    SELECT u.*, r.name AS role_name, r.level AS role_level,
           c.name AS company_name
    FROM users u
    JOIN roles r ON u.role_id = r.id
    LEFT JOIN companies c ON u.company_id = c.id
    $companyFilter
    ORDER BY u.company_id, r.level, u.first_name
")->fetchAll();

$pageTitle = 'Users';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0"><i class="bi bi-people me-2 text-primary"></i>Users</h4>
  <?php if (hasPermission('users','can_add')): ?>
  <a href="<?= BASE_PATH ?>/user_form.php" class="btn btn-primary btn-sm">
    <i class="bi bi-person-plus me-1"></i>Add User
  </a>
  <?php endif; ?>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small" id="usersTable">
        <thead class="table-dark">
          <tr>
            <?php if ($isSA): ?><th>Company</th><?php endif; ?>
            <th>Name</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Role</th>
            <th>Status</th>
            <th>Last Login</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
          <?php if ((int)$u['role_level'] === 1 && !$isSA) continue; // hide super admins from admins ?>
          <tr>
            <?php if ($isSA): ?><td><?= e($u['company_name'] ?? '<em>Super Admin</em>') ?></td><?php endif; ?>
            <td class="fw-semibold"><?= e($u['first_name'] . ' ' . $u['last_name']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td><?= e($u['phone'] ?: '—') ?></td>
            <td>
              <?php
              $roleColor = match((int)$u['role_level']) { 1=>'danger', 2=>'warning', default=>'secondary' };
              ?>
              <span class="badge text-bg-<?= $roleColor ?>"><?= e($u['role_name']) ?></span>
            </td>
            <td>
              <?php $stColor = $u['status'] === 'active' ? 'success' : ($u['status'] === 'suspended' ? 'warning' : 'secondary'); ?>
              <span class="badge text-bg-<?= $stColor ?>"><?= e($u['status']) ?></span>
            </td>
            <td><?= $u['last_login'] ? formatDate($u['last_login']) : '—' ?></td>
            <td>
              <div class="d-flex gap-1">
                <?php if (hasPermission('users','can_edit') && $u['id'] != currentUserId()): ?>
                <a href="<?= BASE_PATH ?>/user_form.php?id=<?= $u['id'] ?>"
                   class="btn btn-xs btn-outline-secondary" title="Edit">
                  <i class="bi bi-pencil"></i>
                </a>
                <?php endif; ?>
                <?php if (hasPermission('users','can_delete') && $u['id'] != currentUserId()): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Delete this user?')">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                  <button type="submit" class="btn btn-xs btn-outline-danger" title="Delete">
                    <i class="bi bi-trash"></i>
                  </button>
                </form>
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

<?php
$extraJs = '$("#usersTable").DataTable({pageLength:25,order:[[0,"asc"]]});';
include __DIR__ . '/includes/footer.php';
?>
