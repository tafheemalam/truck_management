<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
blockSuperAdmin();
requireAdmin();
guard('roles', 'can_view');

$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();

// Handle create/edit/delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        guard('roles', $_POST['id'] ? 'can_edit' : 'can_add');
        $roleId  = (int)($_POST['id'] ?? 0);
        $name    = trim($_POST['name'] ?? '');
        $desc    = trim($_POST['description'] ?? '');
        $level   = (int)($_POST['level'] ?? 3);

        if (!$name) { setFlash('error','Role name required.'); redirect(BASE_PATH.'/roles.php'); }

        // Admins can only create level 3 roles for their company
        if (!$isSA) { $level = 3; $cid = $companyId; }
        else         { $cid = (int)($_POST['company_id'] ?? 0) ?: null; }

        if ($roleId) {
            // can't edit system roles if not SA
            $isSystem = (bool)$db->query("SELECT is_system FROM roles WHERE id=$roleId")->fetchColumn();
            if ($isSystem && !$isSA) { setFlash('error','Cannot edit system roles.'); redirect(BASE_PATH.'/roles.php'); }
            $db->prepare("UPDATE roles SET name=?,description=?,level=? WHERE id=?")->execute([$name,$desc,$level,$roleId]);
        } else {
            $db->prepare("INSERT INTO roles (company_id,name,description,level) VALUES(?,?,?,?)")
               ->execute([$cid,$name,$desc,$level]);
            $roleId = (int)$db->lastInsertId();
        }
        setFlash('success','Role saved.');
        redirect(BASE_PATH . '/role_permissions.php?role_id=' . $roleId);

    } elseif ($action === 'delete') {
        guard('roles','can_delete');
        $roleId = (int)($_POST['role_id'] ?? 0);
        $row    = $db->query("SELECT is_system, company_id FROM roles WHERE id=$roleId")->fetch();
        if (!$row) { setFlash('error','Role not found.'); redirect(BASE_PATH.'/roles.php'); }
        if ($row['is_system']) { setFlash('error','Cannot delete system roles.'); redirect(BASE_PATH.'/roles.php'); }
        if (!$isSA && (int)$row['company_id'] !== (int)$companyId) { setFlash('error','Access denied.'); redirect(BASE_PATH.'/roles.php'); }
        // Unassign users
        $db->prepare("UPDATE users SET role_id = (SELECT id FROM roles WHERE level=3 AND is_system=1 LIMIT 1) WHERE role_id=?")->execute([$roleId]);
        $db->prepare("DELETE FROM role_menus WHERE role_id=?")->execute([$roleId]);
        $db->prepare("DELETE FROM roles WHERE id=?")->execute([$roleId]);
        setFlash('success','Role deleted.');
        redirect(BASE_PATH . '/roles.php');
    }
}

$where = $isSA ? '' : "WHERE (r.company_id IS NULL OR r.company_id = $companyId)";
$roles = $db->query("
    SELECT r.*, COUNT(u.id) AS user_count
    FROM roles r
    LEFT JOIN users u ON u.role_id = r.id AND ($isSA ? 1=1 : u.company_id=$companyId)
    $where
    GROUP BY r.id
    ORDER BY r.level, r.name
")->fetchAll();

$companies = $isSA ? $db->query("SELECT id,name FROM companies WHERE status IN ('active','trial') ORDER BY name")->fetchAll() : [];

$pageTitle = 'Roles & Permissions';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0"><i class="bi bi-shield me-2 text-primary"></i>Roles</h4>
  <?php if (hasPermission('roles','can_add')): ?>
  <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#roleModal">
    <i class="bi bi-plus-lg me-1"></i>Add Role
  </button>
  <?php endif; ?>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small">
        <thead class="table-dark">
          <tr>
            <th>Role Name</th>
            <th>Level</th>
            <th>Description</th>
            <th>System</th>
            <th>Users</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($roles as $r): ?>
          <tr>
            <td class="fw-semibold"><?= e($r['name']) ?></td>
            <td>
              <?php $lc = match((int)$r['level']){1=>'danger',2=>'warning',default=>'secondary'}; ?>
              <span class="badge text-bg-<?= $lc ?>">
                <?= match((int)$r['level']){1=>'Super Admin',2=>'Admin',default=>'User'} ?>
              </span>
            </td>
            <td><?= e($r['description'] ?: '—') ?></td>
            <td><?= $r['is_system'] ? '<span class="badge text-bg-info">System</span>' : '—' ?></td>
            <td><?= $r['user_count'] ?></td>
            <td>
              <div class="d-flex gap-1">
                <a href="<?= BASE_PATH ?>/role_permissions.php?role_id=<?= $r['id'] ?>"
                   class="btn btn-xs btn-outline-primary" title="Permissions">
                  <i class="bi bi-shield-check"></i>
                </a>
                <?php if (!$r['is_system'] || $isSA): ?>
                <?php if (hasPermission('roles','can_edit')): ?>
                <button class="btn btn-xs btn-outline-secondary btn-edit-role"
                        data-id="<?= $r['id'] ?>" data-name="<?= e($r['name']) ?>"
                        data-desc="<?= e($r['description']) ?>" data-level="<?= $r['level'] ?>"
                        title="Edit">
                  <i class="bi bi-pencil"></i>
                </button>
                <?php endif; ?>
                <?php if (!$r['is_system'] && hasPermission('roles','can_delete')): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Delete role?')">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="role_id" value="<?= $r['id'] ?>">
                  <button class="btn btn-xs btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
                <?php endif; ?>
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

<!-- Add/Edit Modal -->
<div class="modal fade" id="roleModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="roleId" value="">
        <div class="modal-header">
          <h5 class="modal-title" id="roleModalTitle">Add Role</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <?php if ($isSA): ?>
          <div class="mb-3">
            <label class="form-label">Company (blank = system role)</label>
            <select name="company_id" class="form-select">
              <option value="">— System Role —</option>
              <?php foreach ($companies as $c): ?>
                <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>
          <div class="mb-3">
            <label class="form-label fw-semibold">Role Name *</label>
            <input type="text" name="name" id="roleName" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Description</label>
            <textarea name="description" id="roleDesc" class="form-control" rows="2"></textarea>
          </div>
          <?php if ($isSA): ?>
          <div class="mb-3">
            <label class="form-label">Level</label>
            <select name="level" id="roleLevel" class="form-select">
              <option value="3">User (3)</option>
              <option value="2">Admin (2)</option>
              <option value="1">Super Admin (1)</option>
            </select>
          </div>
          <?php endif; ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Role</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraJs = '
$(".btn-edit-role").on("click", function() {
  const d = $(this).data();
  $("#roleId").val(d.id);
  $("#roleName").val(d.name);
  $("#roleDesc").val(d.desc);
  if ($("#roleLevel").length) $("#roleLevel").val(d.level);
  $("#roleModalTitle").text("Edit Role");
  new bootstrap.Modal(document.getElementById("roleModal")).show();
});
';
include __DIR__ . '/includes/footer.php';
?>
