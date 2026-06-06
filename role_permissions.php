<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requireAdmin();
guard('roles', 'can_edit');

$roleId    = (int)($_GET['role_id'] ?? 0);
$db        = getDB();
$companyId = currentCompanyId();
$isSA      = isSuperAdmin();

// Load role
$role = $db->query("SELECT * FROM roles WHERE id=$roleId")->fetch();
if (!$role) { setFlash('error','Role not found.'); redirect(BASE_PATH.'/roles.php'); }
if (!$isSA && (int)$role['level'] === 1) { setFlash('error','Access denied.'); redirect(BASE_PATH.'/roles.php'); }

// Load all menus visible to this editor
$menus = $isSA
    ? $db->query("SELECT * FROM menus ORDER BY sort_order")->fetchAll()
    : $db->query("SELECT * FROM menus WHERE min_level >= 3 ORDER BY sort_order")->fetchAll();

// Current permissions
$current = [];
$stmt = $db->prepare("SELECT m.menu_key, rm.* FROM role_menus rm JOIN menus m ON rm.menu_id = m.id WHERE rm.role_id=?");
$stmt->execute([$roleId]);
foreach ($stmt->fetchAll() as $row) { $current[$row['menu_key']] = $row; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    foreach ($menus as $m) {
        $mk    = $m['menu_key'];
        $perms = [
            'can_view'   => !empty($_POST['perms'][$mk]['view'])   ? 1 : 0,
            'can_add'    => !empty($_POST['perms'][$mk]['add'])    ? 1 : 0,
            'can_edit'   => !empty($_POST['perms'][$mk]['edit'])   ? 1 : 0,
            'can_delete' => !empty($_POST['perms'][$mk]['delete']) ? 1 : 0,
            'can_export' => !empty($_POST['perms'][$mk]['export']) ? 1 : 0,
        ];
        $db->prepare("
            INSERT INTO role_menus (role_id, menu_id, can_view, can_add, can_edit, can_delete, can_export)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE can_view=VALUES(can_view), can_add=VALUES(can_add),
              can_edit=VALUES(can_edit), can_delete=VALUES(can_delete), can_export=VALUES(can_export)
        ")->execute([$roleId, $m['id'], $perms['can_view'], $perms['can_add'],
                     $perms['can_edit'], $perms['can_delete'], $perms['can_export']]);
    }
    logActivity(currentUserId(), $companyId, 'edit_role_permissions', 'role', $roleId);
    setFlash('success', 'Permissions saved for role: ' . $role['name']);
    redirect(BASE_PATH . '/roles.php');
}

$pageTitle = 'Role Permissions: ' . $role['name'];
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex align-items-center gap-3 mb-4">
  <a href="<?= BASE_PATH ?>/roles.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
  <div>
    <h4 class="fw-bold mb-0">Permissions: <?= e($role['name']) ?></h4>
    <small class="text-muted">Define what this role can do on each module</small>
  </div>
</div>

<form method="post">
  <?= csrfField() ?>
  <div class="card border-0 shadow-sm">
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead class="table-dark">
            <tr>
              <th style="width:220px">Module / Menu</th>
              <th class="text-center">View</th>
              <th class="text-center">Add</th>
              <th class="text-center">Edit</th>
              <th class="text-center">Delete</th>
              <th class="text-center">Export</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($menus as $m):
              $mk = $m['menu_key'];
              $c  = $current[$mk] ?? [];
            ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <i class="bi <?= e($m['icon'] ?? 'bi-circle') ?> text-muted"></i>
                  <span class="fw-semibold"><?= e($m['name']) ?></span>
                </div>
              </td>
              <?php foreach (['view','add','edit','delete','export'] as $p): ?>
              <td class="text-center">
                <div class="form-check form-check-inline m-0">
                  <input class="form-check-input perm-check" type="checkbox"
                         name="perms[<?= e($mk) ?>][<?= $p ?>]"
                         id="<?= e($mk) ?>_<?= $p ?>"
                         value="1"
                         <?= !empty($c['can_'.$p]) ? 'checked' : '' ?>
                         data-menu="<?= e($mk) ?>" data-perm="<?= $p ?>">
                </div>
              </td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card-footer d-flex justify-content-between align-items-center">
      <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="checkAll">Check All</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="uncheckAll">Uncheck All</button>
      </div>
      <button type="submit" class="btn btn-primary fw-semibold">
        <i class="bi bi-save me-2"></i>Save Permissions
      </button>
    </div>
  </div>
</form>

<?php
$extraJs = '
$("#checkAll").on("click",   function(){ $(".perm-check").prop("checked", true); });
$("#uncheckAll").on("click", function(){ $(".perm-check").prop("checked", false); });

// Auto-check view when other perms are enabled
$(".perm-check").on("change", function() {
  const mk = $(this).data("menu");
  if ($(this).data("perm") !== "view" && $(this).is(":checked")) {
    $("#" + mk + "_view").prop("checked", true);
  }
});
';
include __DIR__ . '/includes/footer.php';
?>
